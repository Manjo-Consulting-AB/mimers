<?php

namespace App\Http\Controllers;

use App\Actions\Estate\RevertDeceasedReport;
use App\Models\Account;
use App\Models\EstateCase;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Länken i mejlet som avbryter en anmälan om dödsfall, se [[ADR-0112 Konto
 * efter dödsfall]] § 9.
 *
 * **Den enda webbdelen i ärendet.** Ärendet sköts annars med `estate:*` över
 * SSH; den här länken finns för att den som får mejlet ska kunna säga att
 * hen lever. Länken ligger utanför `auth` — den som får mejlet är inte
 * nödvändigtvis inloggad, och adressen i sig (en slumpad ULID) är beviset.
 *
 * **En GET får inte avbryta.** Mejlskannrar och länkförhandsvisningar hämtar
 * länkar automatiskt; en GET som nollställde `deceased_status` hade kunnat
 * avbryta en riktig anmälan innan någon hann läsa mejlet. `confirm()` ritar
 * därför bara en bekräftelsesida, och `store()` — som postar till samma
 * adress — är den som avbryter. Samma form som bortkopplingen av en agent.
 *
 * **En använd eller okänd länk ger 404.** Ärendet måste vara kopplat till ett
 * konto som väntar på ett avbrytande, alltså ha `deceased_status = reported`.
 * Efter ett avbrott är statusen NULL, och samma länk svarar 404 på båda
 * metoderna. En ULID som inte finns blir 404 redan i ruttbindningen.
 */
class EstateReportCancelController extends Controller
{
    /**
     * GET — bekräftelsesidan. Rör ingenting.
     */
    public function confirm(Request $request, EstateCase $estateCase): Response
    {
        $this->ensureAwaitingRevert($estateCase);

        return Inertia::render('Estate/CancelReport', [
            // POST:en går till exakt samma adress som sidan kom in på.
            'actionUrl' => $request->fullUrl(),
        ]);
    }

    /**
     * POST — avbryter anmälan och skriver händelsen `reverted`.
     */
    public function store(EstateCase $estateCase, RevertDeceasedReport $revert): Response
    {
        $this->ensureAwaitingRevert($estateCase);

        $revert->handle($estateCase);

        return Inertia::render('Estate/ReportCancelled');
    }

    /**
     * Ärendet ska höra till ett konto som väntar på ett avbrytande. Allt
     * annat är en länk som inte gäller — samma 404, oavsett om den använts,
     * aldrig varit kopplad eller pekar på ett bekräftat dödsfall.
     */
    private function ensureAwaitingRevert(EstateCase $estateCase): void
    {
        $account = $estateCase->account_id === null
            ? null
            : Account::query()->find($estateCase->account_id);

        abort_unless(
            $account !== null && $account->deceased_status === Account::DECEASED_STATUS_REPORTED,
            404,
        );
    }
}
