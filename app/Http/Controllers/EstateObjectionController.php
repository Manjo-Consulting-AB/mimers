<?php

namespace App\Http\Controllers;

use App\Actions\Estate\RecordEstateCaseEvent;
use App\Models\Account;
use App\Models\EstateCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Länken i mejlet vid ett bekräftat dödsfall — den levandes väg tillbaka,
 * se [[ADR-0112 Konto efter dödsfall]] § 9 och issue 586.
 *
 * **En GET får inte skriva.** Mejlskannrar och länkförhandsvisningar hämtar
 * länkar automatiskt. `confirm()` ritar därför bara en sida med en knapp,
 * och `store()` — som postar till samma adress — skriver händelsen. Samma
 * form som App\Http\Controllers\EstateReportCancelController.
 *
 * **Invändningen häver ingenting själv.** Den skriver `objection` i
 * `estate_case_event`, så att personalen ser den i `estate:show`, och rör
 * varken kontots status, ärendets `objection_at` eller något annat. Det är
 * personalen som prövar och häver med `estate:revert`.
 *
 * Länken ligger utanför `auth`: den som får mejlet är inte nödvändigtvis
 * inloggad, och adressen i sig (en slumpad ULID) är beviset. Ett ärende som
 * inte självt är bekräftat, eller inte längre hör till ett bekräftat konto,
 * ger 404 — efter en hävning gäller länken inte, inte heller om ett annat
 * ärende bekräftas för samma konto.
 */
class EstateObjectionController extends Controller
{
    /**
     * Avsändaren på händelsen. Personen själv, utan `--by`.
     */
    private const ACTOR = 'self-service';

    /**
     * Händelsens slag. `EstateCaseEvent::EVENT_TYPES` räknar redan upp det;
     * någon konstant finns ännu inte för det.
     */
    private const EVENT_TYPE = 'objection';

    /**
     * GET — bekräftelsesidan. Rör ingenting.
     */
    public function confirm(Request $request, EstateCase $estateCase): Response
    {
        $this->ensureConfirmed($estateCase);

        return Inertia::render('Estate/Objection', [
            // POST:en går till exakt samma adress som sidan kom in på.
            'actionUrl' => $request->fullUrl(),
        ]);
    }

    /**
     * POST — skriver invändningen och visar kvittot.
     *
     * En upprepad tryckning skriver ingen andra händelse: länken kan hamna i
     * ett mejl som öppnas två gånger, och en invändning är en invändning.
     */
    public function store(EstateCase $estateCase, RecordEstateCaseEvent $record): Response
    {
        $this->ensureConfirmed($estateCase);

        // Ärendet läses under radlås: två samtidiga POST — dubbelklick eller
        // två flikar — ska inte skriva två invändningar. Låset följer samma
        // ordning som de andra estate-actionerna.
        DB::transaction(function () use ($estateCase, $record): void {
            $lockedCase = EstateCase::query()->whereKey($estateCase->getKey())->lockForUpdate()->firstOrFail();

            $redanInvand = $lockedCase->events()
                ->where('type', self::EVENT_TYPE)
                ->exists();

            if (! $redanInvand) {
                $record->handle(
                    case: $lockedCase,
                    type: self::EVENT_TYPE,
                    actor: self::ACTOR,
                );
            }
        });

        return Inertia::render('Estate/ObjectionRecorded');
    }

    /**
     * Just det här ärendet ska vara det bekräftade, och dess konto ska vara
     * bekräftat. Kontot ensamt räcker inte: ett hävt eller obekräftat
     * syskonärende delar konto med det bekräftade. Efter en hävning, eller
     * för ett ärende som aldrig bekräftats, gäller länken inte — samma 404
     * oavsett orsak.
     */
    private function ensureConfirmed(EstateCase $estateCase): void
    {
        $account = $estateCase->account_id === null
            ? null
            : Account::query()->find($estateCase->account_id);

        abort_unless(
            $estateCase->death_verified_at !== null
                && $account !== null
                && $account->isDeceasedConfirmed(),
            404,
        );
    }
}
