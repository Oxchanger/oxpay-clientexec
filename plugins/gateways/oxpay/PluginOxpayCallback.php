<?php
/**
 * OxPay Crypto Payment Gateway Callback Handler for Clientexec 6.x
 *
 * Verifies HMAC-SHA256 webhook signatures and applies OxPay invoice payments
 * idempotently via Clientexec's cPlugin interface.
 *
 * @package   OxPay\Clientexec
 * @author    OxWallet / OxLabs <https://oxwallet.app/oxpay>
 * @license   MIT
 * @version   1.0.0
 * @link      https://github.com/Oxchanger/oxpay-clientexec
 */

require_once 'modules/admin/models/PluginCallback.php';
require_once 'modules/billing/models/class.gateway.plugin.php';
require_once __DIR__ . '/PluginOxpay.php';

class PluginOxpayCallback extends PluginCallback
{
    /**
     * Handle incoming OxPay webhook notifications.
     *
     * @return void
     */
    public function processCallback()
    {
        header('Content-Type: application/json; charset=utf-8');

        $rawBody = file_get_contents('php://input');
        if ($rawBody === false) {
            $rawBody = '';
        }

        $eventHeader = isset($_SERVER['HTTP_X_OXPAY_EVENT']) ? trim((string) $_SERVER['HTTP_X_OXPAY_EVENT']) : '';
        $timestamp   = isset($_SERVER['HTTP_X_OXPAY_TIMESTAMP']) ? trim((string) $_SERVER['HTTP_X_OXPAY_TIMESTAMP']) : '';
        $signature   = isset($_SERVER['HTTP_X_OXPAY_SIGNATURE']) ? trim((string) $_SERVER['HTTP_X_OXPAY_SIGNATURE']) : '';

        $webhookSecret = trim((string) $this->settings->get('plugin_oxpay_Webhook Secret'));
        if ($webhookSecret === '') {
            http_response_code(401);
            echo json_encode(array('ok' => false, 'error' => 'Webhook secret is not configured'));
            return;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $webhookSecret);
        if ($signature === '' || !hash_equals($expected, $signature)) {
            CE_Lib::log(1, 'OxPay Clientexec callback rejected: invalid HMAC-SHA256 signature.');
            http_response_code(401);
            echo json_encode(array('ok' => false, 'error' => 'Invalid HMAC signature'));
            return;
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode(array('ok' => false, 'error' => 'Invalid JSON payload'));
            return;
        }

        $event = $eventHeader !== '' ? $eventHeader : trim((string) ($data['event'] ?? ''));

        if ($event === 'webhook.test') {
            http_response_code(200);
            echo json_encode(array(
                'ok'      => true,
                'message' => 'OxPay Clientexec webhook verified',
            ));
            return;
        }

        $inv = isset($data['invoice']) && is_array($data['invoice']) ? $data['invoice'] : array();

        $rawOrderId = !empty($inv['externalOrderId'])
            ? (string) $inv['externalOrderId']
            : (string) ($inv['orderId'] ?? '');
        $invoiceId  = (int) $rawOrderId;

        if ($invoiceId <= 0) {
            http_response_code(400);
            echo json_encode(array('ok' => false, 'error' => 'Missing or invalid invoice ID'));
            return;
        }

        $status        = strtoupper(trim((string) ($inv['status'] ?? '')));
        $invoiceCode   = trim((string) ($inv['invoiceCode'] ?? ''));
        $txHash        = trim((string) ($inv['txHash'] ?? ''));
        $transactionId = $txHash !== '' ? $txHash : $invoiceCode;
        $symbol        = trim((string) ($inv['symbol'] ?? ''));
        $received      = trim((string) ($inv['receivedCrypto'] ?? ''));

        $amount = 0.0;
        if (isset($inv['fiatAmount']) && is_numeric($inv['fiatAmount'])) {
            $amount = (float) $inv['fiatAmount'];
        } elseif (isset($inv['amount']) && is_numeric($inv['amount'])) {
            $amount = (float) $inv['amount'];
        }

        $cPlugin = new cPlugin($invoiceId, 'oxpay', $this->user);
        $cPlugin->setAmount($amount);
        $cPlugin->setAction('charge');
        $cPlugin->setTransactionID($transactionId);

        if ($status === 'PAID' || $status === 'OVERPAID') {
            // Idempotency guard: prevent duplicate payment application.
            if ($cPlugin->IsPaid() != 1) {
                $note = sprintf(
                    'OxPay payment confirmed (%s %s, status: %s). Tx: %s',
                    $received,
                    $symbol,
                    $status,
                    $transactionId
                );
                $cPlugin->PaymentAccepted($amount, $note, $transactionId);
            }
        } elseif ($status === 'PARTIALLY_PAID') {
            $note = sprintf(
                'OxPay partial payment received (%s %s). Tx: %s',
                $received,
                $symbol,
                $transactionId
            );
            $cPlugin->PaymentPending($note, $transactionId);
            CE_Lib::log(4, 'OxPay Clientexec partial payment on invoice #' . $invoiceId . ': ' . $note);
        } elseif ($status === 'EXPIRED' || $status === 'FAILED') {
            if ($cPlugin->IsPaid() != 1) {
                $note = 'OxPay invoice ' . strtolower($status) . ' (' . $invoiceCode . ').';
                $cPlugin->PaymentRejected($note);
            }
        }

        http_response_code(200);
        echo json_encode(array('ok' => true));
    }
}
