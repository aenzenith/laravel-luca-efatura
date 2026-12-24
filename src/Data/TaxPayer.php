<?php

declare(strict_types=1);

namespace Aenzenith\LucaEFatura\Data;

use Aenzenith\LucaEFatura\Exceptions\UnreadableResponseException;
use Aenzenith\LucaEFatura\Result;
use Carbon\CarbonImmutable;

/**
 * A taxpayer registered with GİB for e-Fatura (or e-İrsaliye).
 *
 * Luca documents the members as "Taxpayertaxcode", "Inboxtaglist", ...;
 * keys are read case-insensitively.
 */
final class TaxPayer
{
    /**
     * "tip" of a label in PkEtiketJson / GbEtiketJson.
     */
    public const E_INVOICE = 1;

    public const E_DESPATCH = 2;

    /**
     * @param  list<string>  $inboxTags  receiver aliases ("urn:mail:defaultpk@...") e-Fatura is sent to
     * @param  list<string>  $outboxTags
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $taxCode,
        public readonly ?string $name,
        public readonly ?string $type,
        public readonly ?CarbonImmutable $registeredAt,
        public readonly array $inboxTags,
        public readonly array $outboxTags,
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $lower = array_change_key_case($data, CASE_LOWER);

        $string = static fn (string $key): ?string => isset($lower[$key]) && is_scalar($lower[$key]) && (string) $lower[$key] !== ''
            ? trim((string) $lower[$key])
            : null;

        $registered = $string('registrationdate');

        /** @var array<string, mixed> $data */
        return new self(
            (string) $string('taxpayertaxcode'),
            $string('taxpayername'),
            $string('type'),
            $registered !== null ? CarbonImmutable::parse($registered, 'Europe/Istanbul') : null,
            self::strings($lower['inboxtaglist'] ?? null),
            self::strings($lower['outboxtaglist'] ?? null),
            $data,
        );
    }

    /**
     * All taxpayer records of a GetTaxPayer-like result.
     *
     * @param  array<string, mixed>  $data
     * @return list<self>
     */
    public static function listFrom(array $data): array
    {
        $lower = array_change_key_case($data, CASE_LOWER);
        $items = Result::asList($lower['taxpayers'] ?? null);

        $taxPayers = [];

        foreach ($items as $item) {
            if (is_array($item)) {
                $taxPayers[] = self::fromArray($item);
            }
        }

        return $taxPayers;
    }

    /**
     * Records of a GetTaxPayerJsonWithPaging result that are registered for
     * one document type, with the labels of that type only. The service
     * lists e-Fatura and e-İrsaliye registrations together; a record without
     * a label of the asked type is not registered for it.
     *
     * A record or label that cannot be read is an error, never "not
     * registered": that would issue e-Arşiv in place of e-Fatura.
     *
     * @param  array<string, mixed>  $data
     * @return list<self>
     *
     * @throws UnreadableResponseException
     */
    public static function listFromJson(array $data, string $taxCode, int $documentType): array
    {
        $lower = array_change_key_case($data, CASE_LOWER);
        $taxPayers = [];

        foreach (Result::asList($lower['taxpayers'] ?? null) as $item) {
            $record = self::jsonRecord($item);

            if (trim((string) $record['taxpayertaxcode']) !== $taxCode) {
                continue;
            }

            if (! array_key_exists('pketiketjson', $record) && ! array_key_exists('gbetiketjson', $record)) {
                throw new UnreadableResponseException("Luca: the taxpayer record of [{$taxCode}] carries no label members.");
            }

            $inbox = self::labels($record['pketiketjson'] ?? null, $documentType, $taxCode);
            $outbox = self::labels($record['gbetiketjson'] ?? null, $documentType, $taxCode);

            if ($inbox === [] && $outbox === []) {
                continue;
            }

            $taxPayers[] = self::fromArray([
                'registrationdate' => $record['estimatedcreationdate'] ?? null,
                'inboxtaglist' => $inbox,
                'outboxtaglist' => $outbox,
            ] + $record);
        }

        return $taxPayers;
    }

    /**
     * One record per tax code, aliases of duplicate records merged.
     *
     * @param  list<self>  $taxPayers
     */
    public static function merge(array $taxPayers): ?self
    {
        $first = $taxPayers[0] ?? null;

        if ($first === null) {
            return null;
        }

        $inbox = [];
        $outbox = [];

        foreach ($taxPayers as $taxPayer) {
            $inbox = [...$inbox, ...$taxPayer->inboxTags];
            $outbox = [...$outbox, ...$taxPayer->outboxTags];
        }

        return new self(
            $first->taxCode,
            $first->name,
            $first->type,
            $first->registeredAt,
            array_values(array_unique($inbox)),
            array_values(array_unique($outbox)),
            $first->raw,
        );
    }

    /**
     * The members of one record, keys in lower case. The response type is
     * not in the schema, so a list of one record can arrive as
     * [element name => record]; that wrapper is removed.
     *
     * @return array<array-key, mixed>
     */
    private static function jsonRecord(mixed $item): array
    {
        if (is_array($item) && count($item) === 1 && is_array(reset($item))) {
            $item = reset($item);
        }

        $record = is_array($item) ? array_change_key_case($item, CASE_LOWER) : [];

        if (! is_scalar($record['taxpayertaxcode'] ?? null)) {
            throw new UnreadableResponseException('Luca: a taxpayer record carries no TaxPayerTaxCode.');
        }

        return $record;
    }

    /**
     * Labels of one document type in '[{"tip": 1, "etiket": "urn:mail:..."}]'.
     *
     * @return list<string>
     */
    private static function labels(mixed $json, int $documentType, string $taxCode): array
    {
        if ($json === null || (is_string($json) && trim($json) === '')) {
            return [];
        }

        $items = is_string($json) ? json_decode($json, true) : null;

        if ($items === null && is_string($json) && strtolower(trim($json)) === 'null') {
            return [];
        }

        if (! is_array($items) || ! array_is_list($items)) {
            throw new UnreadableResponseException("Luca: the labels of [{$taxCode}] are not a JSON list.");
        }

        $labels = [];

        foreach ($items as $item) {
            $item = is_array($item) ? array_change_key_case($item, CASE_LOWER) : [];
            $label = is_string($item['etiket'] ?? null) ? trim($item['etiket']) : '';

            if (! is_numeric($item['tip'] ?? null) || $label === '') {
                throw new UnreadableResponseException("Luca: a label of [{$taxCode}] has no tip or etiket.");
            }

            if ((int) $item['tip'] === $documentType) {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        $strings = [];

        foreach (Result::asList($value) as $item) {
            if (is_scalar($item) && trim((string) $item) !== '') {
                $strings[] = trim((string) $item);
            }
        }

        return $strings;
    }
}
