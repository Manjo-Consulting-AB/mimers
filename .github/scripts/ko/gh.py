"""Allt kön gör mot GitHub. Skrivningar går via REST: `gh pr edit` går via en
GraphQL-mutation som alltid felar i det här repot (Projects classic)."""
import json
import time

from .konfig import GH_REPO, REPO_ROOT
from .proc import kor

API = f"repos/{GH_REPO}"


def _gh(args, check=True, input=None):
    return kor(["gh", *args], cwd=REPO_ROOT, check=check, input=input, timeout=180)


def api(sokvag, metod="GET", data=None, check=True):
    args = ["api", "--method", metod, sokvag]
    if data is not None:
        args += ["--input", "-"]
    res = _gh(args, check=check, input=json.dumps(data) if data is not None else None)
    if res.returncode != 0:
        return None
    return json.loads(res.stdout) if res.stdout.strip() else {}


def api_lista(sokvag):
    """Alla sidor av en lista, en post per rad."""
    res = _gh(["api", "--paginate", "--jq", ".[]", sokvag])
    return [json.loads(r) for r in res.stdout.splitlines() if r.strip()]


# --- issues ---------------------------------------------------------------

def build_issues():
    """Öppna issues med Build, äldst först (strikt FIFO)."""
    res = _gh(["issue", "list", "--state", "open", "--label", "Build", "--search",
               "sort:created-asc", "--limit", "20", "--json", "number,title,labels,body"])
    return [_issue(i) for i in json.loads(res.stdout)]


def issue(nummer):
    res = _gh(["issue", "view", str(nummer), "--json", "number,title,labels,body,state"])
    return _issue(json.loads(res.stdout))


def skapa_issue(titel, kropp, etiketter):
    """Skapar en issue och returnerar numret. Etiketter som saknas skapas först."""
    for etikett in etiketter:
        if _gh(["label", "view", etikett], check=False).returncode == 0:
            continue
        if etikett == "uppföljning":
            _gh(["label", "create", etikett, "--force", "--color", "FBCA04",
                 "--description", "Restes av granskningen; skrivs om till en agentuppgift före bygget"])
        else:
            _gh(["label", "create", etikett, "--force"])
    d = api(f"{API}/issues", "POST", {"title": titel, "body": kropp, "labels": etiketter})
    if not d or not d.get("number"):
        raise RuntimeError(f"Kunde inte skapa issue: {titel}")
    return str(d["number"])


def _issue(i):
    return {"nummer": str(i["number"]), "titel": i["title"], "kropp": i.get("body") or "",
            "etiketter": [e["name"] for e in i.get("labels") or []],
            "oppen": i.get("state", "OPEN") == "OPEN"}


def kommentera(nummer, text):
    """Kommentar på issue eller PR (samma endpoint)."""
    return api(f"{API}/issues/{nummer}/comments", "POST", {"body": text})


def kommentarer(nummer):
    return api_lista(f"{API}/issues/{nummer}/comments?per_page=100")


def andra_kommentar(kommentar_id, text):
    return api(f"{API}/issues/comments/{kommentar_id}", "PATCH", {"body": text})


def satt_etikett(nummer, etikett):
    api(f"{API}/issues/{nummer}/labels", "POST", {"labels": [etikett]}, check=False)


def ta_bort_etikett(nummer, etikett):
    api(f"{API}/issues/{nummer}/labels/{etikett}", "DELETE", check=False)


# --- PR:er ----------------------------------------------------------------

def pr(nummer):
    d = api(f"{API}/pulls/{nummer}")
    return {"nummer": str(d["number"]), "titel": d["title"], "kropp": d.get("body") or "",
            "gren": d["head"]["ref"], "head": d["head"]["sha"], "oppen": d["state"] == "open",
            "mergad": bool(d.get("merged_at")),
            "etiketter": [e["name"] for e in d.get("labels") or []]}


def oppen_pr_for_gren(gren):
    prs = api(f"{API}/pulls?state=open&head={GH_REPO.split('/')[0]}:{gren}") or []
    return str(prs[0]["number"]) if prs else None


def prs_med_etikett(etikett):
    res = _gh(["pr", "list", "--state", "open", "--label", etikett, "--json", "number"], check=False)
    return [str(p["number"]) for p in json.loads(res.stdout or "[]")] if res.returncode == 0 else []


def skapa_pr(titel, kropp, gren):
    """Öppnar PR:en. GraphQL kan svara 504 fast PR:en skapades, så ett fel slås
    upp mot grenen innan det räknas."""
    d = api(f"{API}/pulls", "POST", {"title": titel, "body": kropp, "head": gren, "base": "main"},
            check=False)
    if d and d.get("number"):
        return str(d["number"])
    for _ in range(3):
        time.sleep(10)
        nummer = oppen_pr_for_gren(gren)
        if nummer:
            return nummer
    raise RuntimeError(f"Kunde inte öppna PR för {gren}")


def uppdatera_kropp(nummer, kropp):
    api(f"{API}/pulls/{nummer}", "PATCH", {"body": kropp})


def diff(nummer):
    return _gh(["pr", "diff", str(nummer)]).stdout


def merga(nummer, sha):
    """Squash-merge bunden till `sha`: kommer en push emellan vägrar GitHub."""
    res = _gh(["pr", "merge", str(nummer), "--squash", "--match-head-commit", sha], check=False)
    if res.returncode != 0:
        print(f"  ⚠ merge vägrades: {(res.stderr or res.stdout).strip()}")
    return res.returncode == 0


# --- CI -------------------------------------------------------------------

def check_runs(sha):
    """Senaste check-run per namn på `sha`. Varje `edited` på PR:en startar en
    ny suite som avbryter den förra, så filter=latest räcker inte."""
    d = api(f"{API}/commits/{sha}/check-runs?per_page=100", check=False)
    if d is None:
        return None
    senaste = {}
    for c in d.get("check_runs") or []:
        if c["name"] not in senaste or c["id"] > senaste[c["name"]]["id"]:
            senaste[c["name"]] = c
    return list(senaste.values())


def jobb_steg(jobb_id):
    d = api(f"{API}/actions/jobs/{jobb_id}", check=False) or {}
    return d.get("steps") or []


def annoteringar(check_id):
    return api(f"{API}/check-runs/{check_id}/annotations", check=False) or []


def jobblogg(jobb_id):
    res = _gh(["api", f"{API}/actions/jobs/{jobb_id}/logs"], check=False)
    return res.stdout if res.returncode == 0 else ""


def kor_om_fallerade(gren):
    """Kör om de fallerade jobben i grenens senaste CI-körning. True om det gick."""
    d = api(f"{API}/actions/workflows/ci.yml/runs?branch={gren}&per_page=1", check=False) or {}
    korningar = d.get("workflow_runs") or []
    if not korningar:
        return False
    return _gh(["run", "rerun", str(korningar[0]["id"]), "--failed"], check=False).returncode == 0
