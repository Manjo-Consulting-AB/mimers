<?php

namespace App\Support\Mcp;

use App\Actions\Field\FieldRules;
use App\Exceptions\Api\ApiException;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;

/**
 * Fältet ett serieverktyg arbetar mot, se [[ADR-0115 Seriefält]] § 10 och
 * issue 619.
 *
 * **Fältet måste höra till itemet och vara en serie.** Mängden är
 * App\Actions\Field\FieldRules::applicableFields — containerns fält och
 * itemets egna, utan dem i papperskorgen — samma mängd som REST-ytan i
 * issue 618 slår upp. Ett annat items eget fält, ett fält i en annan
 * container eller ett fält av en annan typ ger 422 `field.not_applicable`
 * med fältets ULID, koden som AGENTS.md § Felformat i API:et beskriver.
 *
 * Klassen finns för att `series_record` och `series_list` ska ställa SAMMA
 * fråga. Skrev varje verktyg sin egen uppslagning hade de kunnat glida isär
 * om vilka fält som är serier — och då hade det ena verktyget skrivit i ett
 * fält det andra inte listade.
 */
final class SeriesField
{
    /**
     * @throws ApiException 422 `field.not_applicable`
     */
    public static function resolve(Container $container, Item $item, string $ulid): ItemField
    {
        $field = FieldRules::applicableFields($container, $item)
            ->where('ulid', $ulid)
            ->first();

        if ($field === null || $field->type !== 'series') {
            throw ApiException::make('field.not_applicable', ['field' => $ulid], 422);
        }

        return $field;
    }
}
