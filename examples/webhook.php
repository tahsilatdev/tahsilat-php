<?php

/**
 * Tahsilat PHP SDK webhook örneği
 *
 * Panelde tanımladığınız webhook adresi bu dosyayı göstermelidir.
 *
 * @package Tahsilat
 */

require_once __DIR__ . '/../init.php';

use Tahsilat\Exception\SignatureVerificationException;
use Tahsilat\Util\Webhook;

try {
    $event = Webhook::constructEvent(
        (string) file_get_contents('php://input'),
        $_SERVER['HTTP_X_TAHSILAT_SIGNATURE'] ?? '',
        (string) getenv('TAHSILAT_WEBHOOK_SECRET')
    );
} catch (SignatureVerificationException $e) {
    http_response_code(400);
    exit;
}

// Siparişi $event->get('transaction_id') ile bulup güncelleyin.

http_response_code(200);
