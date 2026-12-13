<?php

namespace App\Http\Requests\Transaction;

use App\Rules\IsoCurrency;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH /api/containers/{container}/items/{item}/costs/{cost}, se issue 45a §
 * Beslut 12. Varje dokumenterat fält är valfritt; bara skickade fält ändras.
 *
 * **`description` får tömmas men `incurred_on` får bara bytas** (issue 605 ·
 * [[ADR-0114 Format för tal och datum]] § 8). `description: null`, `""` och
 * bara blanktecken lagras som `NULL`. Ett `incurred_on: null` faller på
 * `required`, eftersom kolumnen är NOT NULL och servern aldrig gissar ett
 * datum vid en ändring — dagens datum sätts bara när en rad skapas.
 *
 * `amount` och `currency` tolkas ALLTID som ett par: skickas det ena krävs
 * det andra (`required_with` åt båda hållen). Skälet är att decimalgränsen
 * hänger på valutan — en PATCH som byter EUR till JPY utan att skicka
 * beloppet skulle göra en giltig rad ogiltig i tysthet. Därför har de två
 * fälten INGET `sometimes`: `required_with` är en implicit regel som måste få
 * slå även när fältet är frånvarande, och `sometimes` skulle stänga av den.
 * De övriga fälten är `sometimes` som vanligt.
 *
 * `amount` är en sträng i huvudenhet och formas av MinorUnits i kontrollern
 * (§ Beslut 4 och 5). `currency` normaliseras till versaler och `supplier`
 * trimmas i prepareForValidation() (§ Beslut 11).
 *
 * **En befintlig rad med en kod utanför ISO 4217 står kvar och visas.** Att
 * rätta den i tysthet är just vad [[ADR-0078 Valutor ur ISO 4217]] § 3 och
 * [[ADR-0037 Valutans arv]] vill undvika: raden är sanningen om vad som
 * betalades. En PATCH som bara rör beskrivningen, datumet eller leverantören
 * godtas därför utan att valutan nämns — `required_with` kräver paret först
 * när BELOPPET ändras. Skickas beloppet måste valutan följa med, och då
 * prövas den mot listan som en ny rad: en ogiltig kod kan alltså inte skrivas
 * in, bara stå kvar (ADR-0078 § 1). `alpha|size:3` ersattes av
 * App\Rules\IsoCurrency i issue 1253.
 */
class UpdateItemTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // App\Policies\ContainerPolicy::update() avgör behörighet i
        // kontrollern, inte här — se issue 45a § Beslut 8.
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = $this->all();

        if (isset($data['currency']) && is_string($data['currency'])) {
            $this->merge(['currency' => mb_strtoupper($data['currency'])]);
        }

        if (isset($data['supplier']) && is_string($data['supplier'])) {
            $supplier = trim($data['supplier']);
            $this->merge(['supplier' => $supplier === '' ? null : $supplier]);
        }

        if (isset($data['counterparty']) && is_string($data['counterparty'])) {
            $counterparty = trim($data['counterparty']);
            $this->merge(['counterparty' => $counterparty === '' ? null : $counterparty]);
        }

        // Aliaset under avvecklingstiden (ADR-0102, ADR-0087 § Riktning 15):
        // kommer bara `supplier` läses det som `counterparty`.
        if (! array_key_exists('counterparty', $data) && array_key_exists('supplier', $this->all())) {
            $this->merge(['counterparty' => $this->input('supplier')]);
        }

        if (isset($data['quantity']) && is_string($data['quantity'])) {
            $this->merge(['quantity' => trim($data['quantity'])]);
        }

        // Beskrivningen får tömmas sedan issue 605 ([[ADR-0114 Format för tal
        // och datum]] § 8): `null`, en tom sträng och bara blanktecken lagras
        // alla som `NULL`.
        if (array_key_exists('description', $data) && is_string($data['description'])) {
            $description = trim($data['description']);
            $this->merge(['description' => $description === '' ? null : $description]);
        }

        // ConvertEmptyStringsToNull gör "" till null innan valideringen — se
        // StoreItemTransactionRequest. En tom sträng ska nå MinorUnits, inte falla
        // på validation.string.
        if (array_key_exists('amount', $data) && $data['amount'] === null) {
            $this->merge(['amount' => '']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // `required` är implicit och slår därför även på ett `null` som
            // klienten skickar: datumet får bytas men inte tömmas (issue 605).
            'incurred_on' => ['sometimes', 'required', 'date'],
            'amount' => ['required_with:currency', 'string'],
            'currency' => ['required_with:amount', 'string', new IsoCurrency],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kind' => ['sometimes', 'nullable', 'in:expense,income'],
            'quantity' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:999999999999.999999', 'decimal:0,6'],
            'counterparty' => ['sometimes', 'nullable', 'string', 'max:255'],
            // Bilagorna på samma item (issue 570 · ADR-0109 § Riktning 10).
            // Utelämnad nyckel rör kopplingarna inte; en tom lista tar bort
            // alla. Att varje ULID är en levande bilaga på just det här itemet
            // prövas i App\Actions\Transaction\SyncTransactionAttachments.
            'attachment_ids' => ['sometimes', 'array', 'max:20'],
            'attachment_ids.*' => ['string', 'distinct'],
            // Containerns taggar (ADR-0124 § 2). Regeln om samma container
            // prövas i App\Actions\Transaction\SyncTransactionTags.
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['string', 'distinct'],
        ];
    }
}
