<?php

use Dotenv\Dotenv;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;

/**
 * Svenskan släpps till alla, se [[ADR-0133 Svenska som andra språk]] § 8.
 * Nya konton skapades med `sv_SE` utan att någon hade valt det. Raderna flyttas
 * till `en_GB` så att ingen byter språk utan att ha bett om det. Undantagna är
 * användarna i `SWEDISH_TESTERS` och deras personkonton.
 *
 * Det här är sista gången listan läses. Raden i serverns .env tas bort först
 * efter utrullningen.
 */
return new class extends Migration
{
    public function up(): void
    {
        $list = $this->list();

        $testers = DB::table('user')
            ->get(['id', 'email'])
            ->filter(fn (object $user): bool => in_array(mb_strtolower((string) $user->email), $list, true))
            ->pluck('id')
            ->all();

        $accounts = DB::table('account_user')
            ->join('account', 'account.id', '=', 'account_user.account_id')
            ->where('account.type', 'personal')
            ->where('account_user.role', 'owner')
            ->whereIn('account_user.user_id', $testers)
            ->pluck('account.id')
            ->all();

        DB::table('user')
            ->where('locale', 'sv_SE')
            ->whereNotIn('id', $testers)
            ->update(['locale' => 'en_GB']);

        DB::table('account')
            ->where('locale', 'sv_SE')
            ->whereNotIn('id', $accounts)
            ->update(['locale' => 'en_GB']);
    }

    /** Vilka som hade `sv_SE` före går inte att veta, så inget återställs. */
    public function down(): void {}

    /**
     * Adresserna i gemener. `deploy.sh` kör `config:cache` före `migrate`, och
     * då läses .env inte in: miljövariabeln saknas, så filen läses direkt.
     *
     * @return list<string>
     */
    private function list(): array
    {
        $value = Env::get('SWEDISH_TESTERS')
            ?? Dotenv::createArrayBacked(app()->environmentPath(), app()->environmentFile())->safeLoad()['SWEDISH_TESTERS']
            ?? '';

        return array_values(array_filter(array_map(
            fn (string $address): string => mb_strtolower(trim($address)),
            explode(',', (string) $value),
        )));
    }
};
