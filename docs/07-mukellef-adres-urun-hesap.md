# 7 - Mükellef, adres defteri, ürün, hesap

## Mükellef sorgusu

```php
$taxPayer = Luca::taxPayers()->find('1111111111');    // ?TaxPayer
$taxPayer?->name;
$taxPayer?->inboxTags;       // e-Fatura alias'ları
$taxPayer?->registeredAt;    // CarbonImmutable

Luca::taxPayers()->isEInvoiceUser('1111111111');
Luca::taxPayers()->findDespatch('1111111111');        // e-İrsaliye kaydı
Luca::taxPayers()->search('ÖRNEK', page: 1, perPage: 50);
```

- Boş ya da 10/11 hane olmayan vergi numarası reddedilir: servis boş `TaxPayerTaxCode` ile **tüm**
  mükellefleri listeler.
- `find()` ve `findDespatch()` `GetTaxPayerJsonWithPaging` operasyonunu çağırır ve bütün sayfaları okur.
- Servis e-Fatura ve e-İrsaliye etiketlerini birlikte döner. `find()` yalnız `tip` 1 (e-Fatura),
  `findDespatch()` yalnız `tip` 2 (e-İrsaliye) etiketlerini verir; istenen türde etiketi olmayan
  mükellef için `null` döner. Etiketler okunamazsa `UnreadableResponseException` fırlatılır.
- Kayıtlı olmayan numara için servis `Result=Failed` döner. Hata mesajı "bulunamadı" (Luca'nın
  mesajlarında geçen "bulanamadı" yazımı dahil), "not found", "kayıtlı değil" ya da "mevcut değil"
  içeriyorsa `find()` `null` döner; başka her hata
  `OperationFailedException` fırlatır. Kesinti "mükellef değil" diye okunursa e-Fatura yerine e-Arşiv
  kesilir; bu yüzden tanınmayan mesaj sessizce `null`'a çevrilmez.
- Aynı VKN için birden fazla kayıt dönerse alias'lar birleştirilir.

### Luca API değişikliği (19 Ocak 2027)

Luca, `GetTaxPayer` ve `GetDespatchTaxPayer` metotlarını 19 Ocak 2027'de kapatır. İkisinin yerini
sayfalı `GetTaxPayerJsonWithPaging` alır. Paket 0.1.2 sürümünden itibaren yeni metodu kullanır; bu
tarihten önce güncelleyin:

```bash
composer update aenzenith/laravel-luca-efatura
```

`find()`, `findDespatch()`, `aliases()` ve `isEInvoiceUser()` çağrıları aynı kalır. Kodunuzda şunları
kontrol edin:

- `Luca::call('GetTaxPayer', ...)` ya da `Luca::call('GetDespatchTaxPayer', ...)` ile doğrudan yapılan
  çağrıları `taxPayers()` modülüne ya da `GetTaxPayerJsonWithPaging` operasyonuna taşıyın.
- Testlerdeki `Luca::fake(['GetTaxPayer' => ...])` tanımlarının adını `GetTaxPayerJsonWithPaging`
  yapın. Etiketler artık `InboxTagList` yerine JSON metni olarak verilir:
  `'PkEtiketJson' => '[{"tip": 1, "etiket": "urn:mail:defaultpk@alici.com.tr"}]'`.
- `find()` ve `findDespatch()` sonucundaki `$taxPayer->raw` yeni yanıtın alanlarını küçük harfli
  anahtarlarla taşır (ör. `pketiketjson`).

## Adres kodları ve adres defteri

```php
$book = Luca::addressBook();

$book->cities();
$book->towns();
$book->taxOffices();
$book->searchTaxOffices(cityCode: 6, name: 'Çankaya');
$book->entries(['ReceiverTaxCode' => '1111111111']);
$book->save([$entry], companyType: 1);
$book->delete([$entry]);
```

Bu servisin yanıt şekilleri Luca'nın yayımladığı WSDL'de yoktur; kayıtlar okunduğu gibi dizi olarak
döner.

## Ürün kataloğu

```php
Luca::products()->save([['ProductName' => 'Kalem', 'UnitPrice' => '12.50', 'MeasureUnit' => 'C62']]);
Luca::products()->find(['ProductName' => 'Kalem']);
Luca::products()->delete([['ExternalProductCode' => 'KLM-1']]);
```

## Hesap

```php
Luca::account()->balance();                              // kalan kontör
Luca::account()->validateUser('11111111111', $parola);  // portal kullanıcısı firmaya ait mi
Luca::account()->vendors();                              // alt bayiler
```

## Görüntüleme linki

```php
use Aenzenith\LucaEFatura\Enums\DocumentType;

Luca::documents()->viewerLink($ettn, DocumentType::EArchiveInvoice);
```

Servis linki `http://host:80/...` olarak döndürür; `viewer_link.force_https` açıkken
`https://host/...` yapılır.
