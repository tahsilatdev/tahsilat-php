<?php

/**
 * Tahsilat PHP SDK ödeme örneği
 *
 * Ödeme oluşturur ve alıcıyı ödeme sayfasına yönlendirir.
 *
 * @package Tahsilat
 */

require_once __DIR__ . '/../init.php';

use Tahsilat\Exception\ApiErrorException;
use Tahsilat\Exception\NetworkException;
use Tahsilat\Exception\ValidationException;
use Tahsilat\TahsilatClient;

$tahsilat = new TahsilatClient((string) getenv('TAHSILAT_SECRET_KEY'));

try {
    $payment = $tahsilat->payments->create([
        'amount' => 10000, // 100.00 TL
        'currency' => 'TRY',
        'redirect_url' => 'https://example.com/payment/callback',
        'products' => [
            ['product_name' => 'Test Ürünü', 'price' => 10000],
        ],
        'metadata' => ['order_id' => 'order_12345'],
    ]);

    header('Location: ' . $payment->payment_page_url);
} catch (ValidationException $e) {
    http_response_code(422);
    echo htmlspecialchars($e->getMessage());
} catch (ApiErrorException $e) {
    http_response_code(502);
    echo 'Ödeme başlatılamadı.';
} catch (NetworkException $e) {
    http_response_code(502);
    echo $e->isRequestSent()
        ? 'Ödemenin durumu bilinmiyor, tekrar denemeden önce kontrol edin.'
        : 'Ödeme sunucusuna ulaşılamadı, tekrar deneyin.';
}
