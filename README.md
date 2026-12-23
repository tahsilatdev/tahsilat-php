# Tahsilat PHP SDK

Tahsilat Payment Gateway için resmi PHP SDK.

> ⚠️ **Önemli:** Bu SDK, güvenlik nedeniyle PHP 7.4 ve üzeri sürümleri desteklemektedir. PHP 7.3 ve altı sürümler bilinen güvenlik açıkları içerdiğinden artık desteklenmemektedir. Eğer eski PHP sürümlerinde kullanmanız gerekiyorsa [v1.1.9](https://github.com/tahsilatdev/tahsilat-php/releases/tag/v1.1.9) sürümünü kullanabilirsiniz, ancak bu sürüm artık güncelleme almamaktadır ve kullanımı önerilmemektedir.

## Gereksinimler

- **PHP 7.4.0 veya üzeri** (güvenlik nedeniyle 7.4'ün altındaki sürümler desteklenmemektedir)
- cURL extension
- JSON extension
- mbstring extension
- OpenSSL extension

## Önemli Notlar

- **Canlı ortamda IP izin listesi:** Canlı (live) API çağrıları yalnızca
  panelden tanımladığınız sunucu IP adreslerinden kabul edilir. Entegrasyon
  canlıya alınmadan önce sunucunuzun çıkış IP'sini Tahsilat panelinden
  eklediğinizden emin olun — aksi halde tüm istekler 401 döner.
- **Access token yönetimi otomatiktir:** SDK, access token'ı ilk API
  çağrısında alır, süresi dolmadan (60 sn marj) otomatik yeniler ve 401
  durumunda bir kez tazeleyip isteği tekrarlar. Elle token yönetimi
  gerekmez.

## Kurulum

### Composer ile kurulum (Önerilen):
```bash
composer require tahsilat/tahsilat-php
```

### Manuel kurulum:
```php
require_once '/path/to/tahsilat-php/init.php';
```

## Hızlı Başlangıç

### Client Başlatma
```php
$tahsilat = new \Tahsilat\TahsilatClient('sk_test_YOUR_SECRET_KEY');
```

> **Önemli:** Sadece secret key'ler (`sk_test_*` veya `sk_live_*`) kabul edilir. Public key'ler (`pk_*`) server-side API çağrıları için kullanılamaz.

### Müşteri Oluşturma
```php
$customer = $tahsilat->customers->create([
    'name' => 'John',
    'lastname' => 'Doe',
    'email' => 'john.doe@example.com',
    'phone' => '5551234567',
    'country' => 'TR',
    'city' => 'Istanbul',
    'district' => 'Kadıköy',
    'address' => '123 Main St',
    'zip_code' => '34710',
    'metadata' => [
        'customer_type' => 'premium',
        'source' => 'website'
    ]
]);

echo $customer->id;
```

#### Diğer Müşteri İşlemleri
```php
$customer = $tahsilat->customers->retrieve(20585467989184);

// Kısmi güncelleme yapılmaz: ad, soyad, e-posta, telefon ve ülke zorunludur
$tahsilat->customers->update(20585467989184, [
    'name' => 'John',
    'lastname' => 'Doe',
    'email' => 'john.doe@example.com',
    'phone' => '5559876543',
    'country' => 'TR'
]);

$result = $tahsilat->customers->search(['search' => 'john', 'page' => 1, 'limit' => 50]);

echo $result->meta['total'];
foreach ($result->customers as $customer) {
    echo $customer->getFullName() . PHP_EOL;
}

$tahsilat->customers->delete(20585467989184);
```

Müşteri arama filtreleri: `search`, `customer_id`, `name_lastname`, `email`, `phone`, `customer_date` (`start_date`, `end_date`), `metadata` (`key`, `value`).

### Ürün Oluşturma
```php
$product = $tahsilat->products->create([
    'product_name' => 'Premium Subscription',
    'price' => 9999, // kuruş cinsinden (99.99 TL)
    'description' => 'Aylık premium üyelik',
    'category_id' => 102, // opsiyonel, gönderilmezse varsayılan kategori atanır
    'metadata' => [
        'category' => 'subscription'
    ]
]);

echo $product->id;
echo $product->category_name; // "Yazılım ve Uygulama"
```

Kategori numaralarını API'den alabilirsiniz:
```php
foreach ($tahsilat->products->listCategories() as $group) {
    foreach ($group->categories as $category) {
        echo $group->name . ' / ' . $category['name'] . ': ' . $category['id'] . PHP_EOL;
    }
}
```

#### Diğer Ürün İşlemleri
```php
$product = $tahsilat->products->retrieve(55437751141488);

// Kısmi güncelleme yapılmaz: ürün adı ve fiyat zorunludur
$tahsilat->products->update(55437751141488, [
    'product_name' => 'Premium Subscription',
    'price' => 12999,
    'category_id' => 102 // gönderilmezse mevcut kategori korunur
]);

// Mevcut metadata'nın tamamının yerine geçer
$tahsilat->products->updateMetadata(55437751141488, ['category' => 'subscription']);

$result = $tahsilat->products->search([
    'financial' => ['price' => 10000, 'operator' => '>='],
    'limit' => 50
]);

echo $result->meta['total'];
foreach ($result->products as $product) {
    echo $product->product_name . PHP_EOL;
}

$tahsilat->products->delete(55437751141488);
```

> **Önemli:** Abonelik ürününü güncellerken `is_recurring`, `billing_interval` ve `interval_count` alanlarını da gönderin; gönderilmezse ürün tek seferlik ürüne döner.

Ürün arama filtreleri: `product_id`, `product_name`, `financial` (`price`, `operator`), `product_date` (`start_date`, `end_date`), `metadata` (`key`, `value`).

### Ödeme Oluşturma

#### Ürün Bilgileri ile
```php
$payment = $tahsilat->payments->create([
    'amount' => 20000, // kuruş cinsinden (200.00 TL)
    'currency' => 'TRY',
    'redirect_url' => 'https://example.com/payment/callback',
    'products' => [
        [
            'product_name' => 'Ürün 1',
            'price' => 10000,
            'description' => 'Birinci ürün'
        ],
        [
            'product_name' => 'Ürün 2',
            'price' => 10000,
            'description' => 'İkinci ürün'
        ]
    ],
    'metadata' => [
        'order_id' => 'order_12345'
    ],
    'description' => 'Sipariş #12345'
]);

echo $payment->payment_page_url; // Ödeme sayfası URL'i
echo $payment->transaction_id;   // İşlem ID
```

#### Kayıtlı Ürün ID'leri ile
```php
$payment = $tahsilat->payments->create([
    'amount' => 20000,
    'currency' => 'TRY',
    'redirect_url' => 'https://example.com/payment/callback',
    'product_ids' => [55437751141488, 84920468860151],
    'customer_id' => 20585467989184
]);
```

### Abonelik (Tekrarlayan Ödeme)

Abonelik, ürün üzerinde tanımlanır; ayrı bir endpoint yoktur. Önce abonelik ürünü oluşturun, sonra bu ürünle normal bir ödeme başlatın. Müşteri ilk ödemeyi 3D Secure ile tamamladığında abonelik otomatik oluşur.

```php
use Tahsilat\Util\StatusConstants;

// 1. Abonelik ürünü
$product = $tahsilat->products->create([
    'product_name' => 'Premium Üyelik',
    'price' => 49900,
    'is_recurring' => true,
    'billing_interval' => StatusConstants::BILLING_INTERVAL_MONTH, // 1 gün, 2 hafta, 3 ay, 4 yıl
    'interval_count' => 1,
]);

echo $product->getRecurringText(); // "Aylık"

// 2. İlk ödeme
$payment = $tahsilat->payments->create([
    'amount' => 49900,
    'currency' => 'TRY',
    'customer_id' => 50012535976895,
    'product_ids' => [$product->id],
    // Birden fazla abonelik destekli POS'unuz varsa zorunlu:
    // 'subscription_credential_id' => 123,
]);
```

#### İlk Çekim Tarihi ve İlk Ödeme Tutarı

Otomatik çekimler varsayılan olarak ilk ödemenin yapıldığı günü izler. Her ayın belli bir gününde çekim için ürüne `billing_day` (1-28, yalnız her ay yenilenen ürünler) verin ya da ödemede `first_charge_date` gönderin:

```php
$payment = $tahsilat->payments->create([
    'amount' => 250000,
    'currency' => 'TRY',
    'product_ids' => [$product->id],
    'first_charge_date' => '2027-01-01',
    'prorate_first_payment' => true,      // ilk ödemeyi kalan gün sayısına göre Tahsilat hesaplar
    // 'first_payment_amount' => 80600,   // ya da ilk ödeme tutarını siz belirleyin
]);
```

`amount` her zaman ürünlerin toplam tutarıdır; bu alanlar yalnız ilk ödemede çekilen tutarı değiştirir. `prorate_first_payment` ile `first_payment_amount` birlikte gönderilemez. Tüm kurallar: [docs.tahsilat.com](https://docs.tahsilat.com/api-reference/subscriptions).

Sonraki dönem tahsilatları yeni bir `transaction_id` ile ayrı işlem olarak gelir; işlem sonucu ve webhook yükündeki `subscription` bloğu abonelik kimliğini ve dönem numarasını taşır (abonelik dışı işlemlerde `null`).

```php
$transaction = $tahsilat->transactions->retrieve(75690998341504);

if ($transaction->hasSubscription()) {
    $subscriptionId = $transaction->getSubscriptionId();
    $cycleNumber = $transaction->getSubscriptionCycleNumber();   // 0 = ilk 3D ödeme
    $isFirst = $transaction->isInitialSubscriptionPayment();
    $statusText = $transaction->getSubscriptionStatusTextTr();  // "Aktif", "Ödeme Bekliyor", ...
}
```

Abonelik özelliği sınırlı erişimdedir; hesabınızda etkin değilse istekler `4002` ya da `4007` hata koduyla reddedilir.

#### Abonelik İptali

Aboneliği `subscriptions->cancel()` ile iptal edersiniz. Abonelik kimliği, işlem sonucundaki ya da webhook'taki `subscription.subscription_id` değeridir. İstek Secret Key ile yapılmalıdır.

```php
use Tahsilat\Exception\ApiErrorException;

try {
    $cancellation = $tahsilat->subscriptions->cancel($transaction->getSubscriptionId());

    echo $cancellation->subscription_id; // 30655095022664
    echo $cancellation->status_text;     // "cancelled"
    echo $cancellation->cancelled_at;    // "2026-11-21T16:32:56+03:00"
    $cancellation->isCancelled();        // true
} catch (ApiErrorException $e) {
    // 422 / 901: abonelik bulunamadı, başka firmaya ait ya da kimlik 14 haneli değil
    echo $e->getMessage();
}
```

- İptal anında geçerlidir ve geri alınamaz; yeni tahsilat yapılmaz, önceki ödemeler iade edilmez.
- Tekrar çağrılabilir: zaten iptal edilmiş abonelikte hata fırlamaz, `cancelled_at` ilk iptalin tarihidir.

İşlem sonucundaki `customer` bloğu işlemin müşterisini ve müşteriye tanımlı metadata'yı taşır (müşteri yoksa ya da silindiyse `null`):

```php
$transaction = $tahsilat->transactions->retrieve(75690998341504);

if ($transaction->hasCustomer()) {
    $customerId = $transaction->getCustomerId();
    $email = $transaction->getCustomer()['email'];
    $accountCode = $transaction->getCustomerMetadataValue('cari_kodu');
    $customerMetadata = $transaction->getCustomerMetadataAsKeyValue();
}
```

### İşlem Sorgulama
```php
$transaction = $tahsilat->transactions->retrieve(78810412652494);

echo $transaction->transaction_id;
echo $transaction->payment_status_text; // success, fail, incomplete
echo $transaction->transaction_status_text; // completed, pending, cancelled
echo $transaction->amount;

// Başarı kontrolü
if ($transaction->isSuccess()) {
    echo "Ödeme başarılı!";
}

if ($transaction->isFail()) {
    echo "Ödeme başarısız: " . $transaction->transaction_message;
}
```

### İade İşlemi
```php
$refund = $tahsilat->transactions->refund([
    'transaction_id' => 78810412652494,
    'amount' => 5000, // Kısmi iade (50.00 TL)
    'description' => 'Müşteri talebi ile iade'
]);
```

### BIN Sorgulama
```php
$bin = $tahsilat->binLookup->detail([
    'bin_number' => '48945550'
]);

echo $bin->bank_name;
echo $bin->card_type;    // credit, debit
echo $bin->card_brand;   // visa, mastercard
```

### Komisyon Sorgulama
```php
$commissions = $tahsilat->commissions->search();

foreach ($commissions as $commission) {
    // Her satır hangi POS'a ve hangi kart senaryosuna ait olduğunu taşır:
    // pos_name + installment + card_type + is_on_us + is_foreign
    echo $commission->getBankName() . ' — ';
    echo $commission->installment_text . ': %' . $commission->commission_rate;
    echo ' (' . ($commission->card_type ?? 'tüm kartlar');
    echo $commission->isForeign() ? ', yabancı' : ', yerli';
    echo $commission->is_on_us === null ? '' : ($commission->is_on_us ? ', on-us' : ', not-on-us');
    echo ')' . PHP_EOL;
}
```

## Response Kullanımı

Tüm API yanıtları resource objeleri olarak döner. Bu objeler üzerinde çeşitli metodlar kullanabilirsiniz:

```php
$transaction = $tahsilat->transactions->retrieve(11810465249113);

// Tek değer alma
echo $transaction->amount;
echo $transaction->get('amount');
echo $transaction->get('transaction_id');

// Tüm veriyi array olarak alma
$data = $transaction->toArray();
print_r($data);

// JSON olarak alma
echo $transaction->toJson();
echo $transaction->toJson(JSON_PRETTY_PRINT);

// Değer kontrolü
if ($transaction->has('metadata')) {
    // metadata alanı mevcut
}

if ($transaction->isNull('transaction_code')) {
    // transaction_code null
}
```

## Konfigürasyon

```php
$tahsilat = new \Tahsilat\TahsilatClient('sk_test_YOUR_SECRET_KEY', [
    'max_retries' => 5,
    'timeout' => 120,
    'connect_timeout' => 60,
    'verify_ssl_certs' => true
]);

// Veya setter ile
$tahsilat->setConfig('timeout', 120);
```

Ayarlar yalnız verildikleri istemciye aittir. Aynı süreçte canlı ve sandbox istemcisini birlikte kullanabilirsiniz.

## Hata Yönetimi

```php
use Tahsilat\Exception\ApiErrorException;
use Tahsilat\Exception\NetworkException;
use Tahsilat\Exception\RateLimitException;
use Tahsilat\Exception\TahsilatException;
use Tahsilat\Exception\ValidationException;

try {
    $payment = $tahsilat->payments->create([
        'amount' => 10000,
        'currency' => 'TRY'
    ]);
} catch (ValidationException $e) {
    // Alan hataları: ['amount' => ['...']]
    print_r($e->getValidationErrors());
} catch (RateLimitException $e) {
    // Kaç saniye beklenmesi gerektiği (API bildirmediyse null)
    echo $e->getRetryAfter();
} catch (ApiErrorException $e) {
    // Diğer tüm API hataları
    echo $e->getMessage();
    echo $e->getHttpStatus();
    echo $e->getErrorCode();
} catch (NetworkException $e) {
    if ($e->isRequestSent()) {
        // İstek API'ye ulaşmış olabilir: ödemeyi tekrar göndermeden önce işlemi kontrol edin
    } else {
        // İstek gönderilmedi: güvenle tekrar denenebilir
    }
} catch (TahsilatException $e) {
    // Geçersiz API anahtarı ya da istek gönderilmeden reddedilen parametre
    echo $e->getMessage();
}
```

| Sınıf | Ne zaman |
|---|---|
| `ValidationException` | HTTP 400, 422 ya da alan hatası içeren yanıt |
| `ApiAuthenticationException` | HTTP 401, 403 |
| `PaymentException` | HTTP 402 |
| `NotFoundException` | HTTP 404 |
| `ConflictException` | HTTP 409 |
| `RateLimitException` | HTTP 429 |
| `ApiErrorException` | Diğer API hataları; yukarıdakilerin hepsi bu sınıftan türer |
| `NetworkException` | API'ye ulaşılamadı ya da bağlantı yanıt gelmeden koptu |
| `AuthenticationException` | API anahtarının biçimi geçersiz |
| `InvalidRequestException` | Kimlik eksik ya da sayısal değil; `transactions->retrieve()` için işlem bulunamadı |

SDK, ödeme ve iade gibi yazma isteklerini yalnız bağlantı hiç kurulamadıysa tekrar dener; istek API'ye ulaşmış olabilecekse tekrar göndermez.

Çalışan örnekler için [`examples/`](examples) klasörüne bakın.

## API Key Türleri

| Key Türü | Format | Kullanım |
|----------|--------|----------|
| Secret Test | `sk_test_*` | Test ortamı - tam erişim |
| Secret Live | `sk_live_*` | Canlı ortam - tam erişim |

> **Not:** Public key'ler (`pk_test_*`, `pk_live_*`) bu SDK ile kullanılamaz. Client-side işlemler için JavaScript SDK kullanın.

## Webhook Doğrulama

> **Uyarı:** Webhook endpoint'iniz harici bir POST isteği aldığı için CSRF korumasından muaf tutulmalıdır. Laravel kullanıyorsanız webhook route'unu CSRF doğrulamasından hariç tutun, aksi takdirde 419 hatası alırsınız.

Her webhook isteği `X-Tahsilat-Signature` başlığı ile HMAC-SHA256 imzası içerir. İmza formatı: `t=timestamp,v1=signature`.

```php
use Tahsilat\Util\Webhook;

$payload = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_TAHSILAT_SIGNATURE'] ?? '';
$webhookSecret = 'whkey_your_webhook_secret';

try {
    $event = Webhook::constructEvent($payload, $signature, $webhookSecret);
    
    // Event tipine göre işlem yapın
    if ($event->isSuccess()) {
        $transactionId = $event->getTransactionId();
        // Ödeme başarılı işlemleri
    }
    
    if ($event->isFail()) {
        // Ödeme başarısız işlemleri
    }

    if ($event->hasSubscription()) {
        // Abonelik tahsilatı: subscription_id ile aboneliği, cycle_number ile dönemi eşleştirin
        $subscriptionId = $event->getSubscriptionId();
        $cycleNumber = $event->getSubscriptionCycleNumber();
    }
    
    http_response_code(200);
} catch (\Tahsilat\Exception\SignatureVerificationException $e) {
    http_response_code(400);
    echo 'Geçersiz imza';
}
```

```markdown
- **HMAC-SHA256 webhook imzası** - Webhook istekleri timestamp ve payload ile imzalanır
```

## PHP Sürüm Uyumluluğu

Bu SDK PHP 7.4'den PHP 8.4'e kadar tüm sürümlerle uyumludur.

| PHP Sürümü | Durum |
|------------|-------|
| 5.x - 7.3  | ❌ Desteklenmiyor |
| 7.4 - 8.5  | ✅ Destekleniyor |

## Güvenlik

Bu SDK aşağıdaki güvenlik önlemlerini içerir:

- **Minimum PHP 7.4 gereksinimi**
- **SSL sertifika doğrulama** - Varsayılan olarak aktif
- **HMAC-SHA256 webhook imzası** - Webhook istekleri timestamp ve payload ile imzalanır
- **Timing-safe string comparison** - Webhook imza doğrulamasında timing attack koruması
- **Header injection koruması** - HTTP header'larında CR/LF karakterleri temizlenir
- **SSRF koruması** - HTTP redirect'ler devre dışı

## Lisans

MIT License - detaylar için LICENSE dosyasına bakın.

## Destek

- Dokümantasyon: [https://docs.tahsilat.com](https://docs.tahsilat.com)
- E-posta: info@tahsilat.com
