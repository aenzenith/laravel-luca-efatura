<?php

declare(strict_types=1);

namespace Aenzenith\LucaEFatura\Modules;

use Aenzenith\LucaEFatura\Company;
use Aenzenith\LucaEFatura\Data\Page;
use Aenzenith\LucaEFatura\Data\TaxPayer;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * GİB taxpayer lookups (AddressBookService).
 */
class TaxPayers extends Module
{
    /**
     * İşNet answers Result=Failed with one of these when the tax code is
     * not registered; every other failure is an error and is thrown.
     * Luca's own messages also spell "bulunamadı" as "bulanamadı" (official
     * SearchInvoice sample), so both spellings are matched.
     */
    private const NOT_FOUND = '/bul[ua]namad|not found|kay[ıi]tl[ıi] de[ğg]il|mevcut de[ğg]il/iu';

    /**
     * Records per page of a lookup (Luca: 1 to 10000). One tax code has a
     * handful of records; the remaining pages are read when there are more.
     */
    private const LOOKUP_PAGE_SIZE = 100;

    /**
     * The e-Fatura registration of a VKN/TCKN, or null when it is not
     * registered (send e-Arşiv to it instead).
     */
    public function find(string $taxCode): ?TaxPayer
    {
        return $this->lookup($taxCode, TaxPayer::E_INVOICE);
    }

    /**
     * The e-İrsaliye registration of a VKN/TCKN.
     */
    public function findDespatch(string $taxCode): ?TaxPayer
    {
        return $this->lookup($taxCode, TaxPayer::E_DESPATCH);
    }

    public function isEInvoiceUser(string $taxCode): bool
    {
        return $this->find($taxCode) !== null;
    }

    /**
     * Receiver aliases ("urn:mail:defaultpk@...") e-Fatura can be sent to.
     *
     * @return list<string>
     */
    public function aliases(string $taxCode): array
    {
        return $this->find($taxCode)->inboxTags ?? [];
    }

    /**
     * @return Page<TaxPayer>
     */
    public function search(
        ?string $name = null,
        int $page = 1,
        int $perPage = 50,
        ?DateTimeInterface $registeredFrom = null,
        ?DateTimeInterface $registeredUntil = null,
    ): Page {
        $result = $this->call('GetTaxPayerWithPaging', [
            'MaxRegistrationDate' => $registeredUntil,
            'MinRegistrationDate' => $registeredFrom,
            'PagingRequest' => self::paging($page, $perPage),
            'TaxPayerName' => $name,
        ]);

        return Page::from(TaxPayer::listFrom($result->data()), $result->get('PagingResponse'), $page, $perPage);
    }

    public static function isNotFoundMessage(?string $message): bool
    {
        return $message !== null && preg_match(self::NOT_FOUND, $message) === 1;
    }

    /**
     * GetTaxPayer and GetDespatchTaxPayer are closed on 2027-01-19; both
     * registrations are read from GetTaxPayerJsonWithPaging.
     */
    private function lookup(string $taxCode, int $documentType): ?TaxPayer
    {
        $taxCode = trim($taxCode);

        // An empty TaxPayerTaxCode lists every registered taxpayer.
        if (! Company::isTaxCode($taxCode)) {
            throw new InvalidArgumentException("Luca: [{$taxCode}] is not a VKN (10 digits) or TCKN (11 digits).");
        }

        $taxPayers = [];
        $page = 1;

        do {
            $result = $this->connection->attempt('GetTaxPayerJsonWithPaging', [
                'PagingRequest' => self::paging($page, self::LOOKUP_PAGE_SIZE),
                'TaxPayerTaxCode' => $taxCode,
            ]);

            if ($result->failed()) {
                if ($page === 1 && self::isNotFoundMessage($result->errorMessage())) {
                    return null;
                }

                $result->throw();
            }

            $taxPayers = [...$taxPayers, ...TaxPayer::listFromJson($result->data(), $taxCode, $documentType)];

            $total = $result->get('PagingResponse.TotalNumberOfPages');
        } while (is_numeric($total) && $page++ < (int) $total);

        return TaxPayer::merge($taxPayers);
    }
}
