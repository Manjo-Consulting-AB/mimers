"""Git: worktrees, ändringar, commit och push.

Repot ligger på en NFS-mount monterad `hard`: en trög NAS ger aldrig ett fel,
git blockerar bara. Kommandon som rör nätet eller objektlagret har därför ett
tak, och ett första timeout följs av en gc (lösa objekt är den vanligaste
orsaken) och ett omförsök.
"""
import os
import shutil

from .konfig import GIT_TIMEOUT, LOSA_OBJEKT_TAK, REPO_ROOT, WORKTREE_BASE
from .proc import kor


def git(args, cwd, check=True):
    return kor(["git", *args], cwd=cwd, check=check)


def natverk(args, cwd, check=True):
    try:
        return kor(["git", *args], cwd=cwd, check=check, timeout=GIT_TIMEOUT)
    except TimeoutError as e:
        print(f"  ⚠ {e} - packar objektlagret och försöker igen")
        underhall(tvinga=True)
        return kor(["git", *args], cwd=cwd, check=check, timeout=GIT_TIMEOUT)


def underhall(tvinga=False):
    """`git gc` när lösa objekt passerat taket (gits egen gräns, 6700, är för
    hög för NFS: pushen läser varje löst objekt över nätet)."""
    try:
        losa = len(os.listdir(os.path.join(REPO_ROOT, ".git", "objects", "17"))) * 256
    except OSError:
        losa = 0
    if tvinga or losa >= LOSA_OBJEKT_TAK:
        print(f"--> git gc (~{losa} lösa objekt)")
        kor(["git", "gc", "--quiet"], cwd=REPO_ROOT, check=False, timeout=GIT_TIMEOUT)


def head(cwd):
    return git(["rev-parse", "HEAD"], cwd).stdout.strip()


def worktree(gren, finns_pa_origin):
    """Färsk worktree för `gren`: från origin/main för en ny gren, annars från
    grenen på origin."""
    os.makedirs(WORKTREE_BASE, exist_ok=True)
    sokvag = os.path.join(WORKTREE_BASE, gren.replace("/", "-"))
    natverk(["fetch", "origin", "main"] + ([gren] if finns_pa_origin else []), REPO_ROOT)
    ta_bort_worktree(sokvag, gren)
    fran = f"origin/{gren}" if finns_pa_origin else "origin/main"
    git(["worktree", "add", sokvag, "-b", gren, fran], REPO_ROOT)
    return sokvag


def ta_bort_worktree(sokvag, gren=None):
    """Tar bort worktreen även när git inte längre känner igen katalogen (en
    dödad körning lämnar vendor/ och node_modules/ utan git-koppling)."""
    git(["worktree", "remove", "--force", sokvag], REPO_ROOT, check=False)
    if os.path.isdir(sokvag):
        shutil.rmtree(sokvag, ignore_errors=True)
    git(["worktree", "prune"], REPO_ROOT, check=False)
    if gren:
        git(["branch", "-D", gren], REPO_ROOT, check=False)


def bas(cwd):
    return git(["merge-base", "HEAD", "origin/main"], cwd).stdout.strip()


def diff_sedan(cwd, sha):
    """Diffen från `sha` till HEAD, eller None när den inte går att ta fram
    (sha:n finns inte i worktreen efter en force-push eller rebase)."""
    res = git(["diff", f"{sha}..HEAD"], cwd, check=False)
    return res.stdout if res.returncode == 0 else None


def ocommittat(cwd):
    """Sant om arbetsträdet har ändringar. Agenterna får inte committa (se
    agent.py), så det här är hela frågan "gjorde agenten något"."""
    return bool(git(["status", "--porcelain"], cwd).stdout.strip())


def aterstall(cwd, sha):
    git(["reset", "--hard", sha], cwd)
    git(["clean", "-fd"], cwd)


def commit(cwd, meddelande):
    """Committar allt ocommittat. Returnerar listan över ändrade filer, tom
    om det inte fanns något att committa."""
    git(["add", "-A"], cwd)
    filer = [f for f in git(["diff", "--cached", "--name-only"], cwd).stdout.splitlines() if f]
    if filer:
        git(["commit", "-q", "-m", meddelande], cwd)
    return filer


def push(cwd, gren, tvinga=False):
    natverk(["push", "origin", f"HEAD:refs/heads/{gren}"] + (["--force"] if tvinga else []), cwd)
