<?php
/**
 * OxPay Crypto Payment Gateway Plugin for Clientexec 6.x
 *
 * Accept USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, ERC-20), USDC, TON, SOL,
 * BTC, and more in Clientexec 6.x via OxPay (Non-Custodial or Custodial mode).
 *
 * @package   OxPay\Clientexec
 * @author    OxWallet / OxLabs <https://oxwallet.app/oxpay>
 * @license   MIT
 * @version   1.0.0
 * @link      https://github.com/Oxchanger/oxpay-clientexec
 */

require_once 'modules/admin/models/GatewayPlugin.php';

class PluginOxpay extends GatewayPlugin
{
    public const PLUGIN_VERSION = '1.0.0';

    /**
     * Define Clientexec gateway configuration variables.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getVariables()
    {
        return array(
            lang('Plugin Name') => array(
                'type'        => 'hidden',
                'description' => lang('How CE sees this plugin (not to be confused with the Signup Name).'),
                'value'       => lang('OxPay Crypto'),
            ),
            lang('API Base URL') => array(
                'type'        => 'text',
                'description' => lang('OxPay API endpoint base URL. Default: https://oxwallet.app'),
                'value'       => 'https://oxwallet.app',
            ),
            lang('API Key') => array(
                'type'        => 'password',
                'description' => lang('Your OxPay Live (oxp_live_...) or Sandbox (oxp_test_...) API key (X-OxPay-Key).'),
                'value'       => '',
            ),
            lang('Webhook Secret') => array(
                'type'        => 'password',
                'description' => lang('HMAC-SHA256 secret used to verify incoming X-OxPay-Signature webhook headers.'),
                'value'       => '',
            ),
            lang('Custody Mode') => array(
                'type'        => 'options',
                'description' => lang('Settlement mode override: Store Default, Non-Custodial Direct Wallet, or Custodial Vault.'),
                'options'     => array(
                    ''              => 'Use Store Default',
                    'non_custodial' => 'Non-Custodial (Direct to Merchant Wallet)',
                    'custodial'     => 'Custodial (OxPay Merchant Vault)',
                ),
                'value'       => '',
            ),
            lang('In Signup') => array(
                'type'        => 'yesno',
                'description' => lang('Select YES if you want this gateway available on the signup form.'),
                'value'       => '1',
            ),
            lang('Signup Name') => array(
                'type'        => 'text',
                'description' => lang('Label shown to clients during checkout and signup.'),
                'value'       => 'Pay with Crypto (OxPay - USDT, TON, SOL, BTC)',
            ),
            lang('Dummy Plugin') => array(
                'type'        => 'hidden',
                'description' => lang('1 = Only used to specify a billing type for a customer.'),
                'value'       => '0',
            ),
            lang('Auto Payment') => array(
                'type'        => 'hidden',
                'description' => lang('No description'),
                'value'       => '0',
            ),
            lang('30 Day Billing') => array(
                'type'        => 'hidden',
                'description' => lang('Select YES if you want Clientexec to treat monthly billing by 30 day intervals.'),
                'value'       => '0',
            ),
            lang('Check CVV2') => array(
                'type'        => 'hidden',
                'description' => lang('Select YES if you want to accept CVV2 for this plugin.'),
                'value'       => '0',
            ),
        );
    }

    /**
     * Initiate a one-time crypto payment by creating an OxPay invoice and redirecting to checkout.
     *
     * @param array<string, mixed> $params
     * @return string
     */
    public function singlepayment($params)
    {
        $apiUrl      = !empty($params['plugin_oxpay_API Base URL']) ? trim((string) $params['plugin_oxpay_API Base URL']) : 'https://oxwallet.app';
        $apiKey      = isset($params['plugin_oxpay_API Key']) ? trim((string) $params['plugin_oxpay_API Key']) : '';
        $custodyMode = isset($params['plugin_oxpay_Custody Mode']) ? trim((string) $params['plugin_oxpay_Custody Mode']) : '';

        if ($apiKey === '') {
            return 'OxPay API Key is not configured.';
        }

        if (!in_array($custodyMode, array('', 'non_custodial', 'custodial'), true)) {
            $custodyMode = '';
        }

        $invoiceId = isset($params['invoiceNumber']) ? (string) $params['invoiceNumber'] : '';
        $amount    = number_format((float) ($params['invoiceTotal'] ?? 0), 2, '.', '');
        $currency  = strtoupper((string) ($params['userCurrency'] ?? 'USD'));
        $baseUrl   = rtrim((string) ($params['clientExecURL'] ?? ''), '/');

        $returnUrl  = !empty($params['invoiceviewURLSuccess'])
            ? (string) $params['invoiceviewURLSuccess']
            : ($baseUrl . '/index.php?fuse=billing&controller=invoice&view=invoice&id=' . rawurlencode($invoiceId));
        $cancelUrl  = !empty($params['invoiceviewURLCancel'])
            ? (string) $params['invoiceviewURLCancel']
            : ($baseUrl . '/index.php?fuse=billing&controller=invoice&view=invoice&id=' . rawurlencode($invoiceId));
        $webhookUrl = $baseUrl . '/plugins/gateways/oxpay/callback.php';

        $companyName = !empty($params['companyName']) ? (string) $params['companyName'] : 'Clientexec';
        $customerEmail = isset($params['userEmail']) ? (string) $params['userEmail'] : '';
        $customerName  = trim(
            (isset($params['userFirstName']) ? (string) $params['userFirstName'] : '') . ' ' .
            (isset($params['userLastName']) ? (string) $params['userLastName'] : '')
        );

        $payload = array(
            'amount'      => $amount,
            'currency'    => $currency,
            'orderId'     => $invoiceId,
            'title'       => $companyName . ' Invoice #' . $invoiceId,
            'custodyMode' => $custodyMode,
            'returnUrl'   => $returnUrl,
            'cancelUrl'   => $cancelUrl,
            'webhookUrl'  => $webhookUrl,
            'customer'    => array(
                'email' => $customerEmail,
                'name'  => $customerName,
            ),
            'metadata'    => array(
                'platform'      => 'clientexec',
                'pluginVersion' => self::PLUGIN_VERSION,
            ),
        );

        $response = self::apiRequest($apiUrl, $apiKey, 'POST', '/v1/pay/invoices', $payload);

        if (!$response['ok'] || empty($response['data']['invoice']['checkoutUrl'])) {
            $err = $response['error'] !== '' ? $response['error'] : 'Could not create OxPay invoice.';
            return 'OxPay error: ' . $err;
        }

        $checkoutUrl = (string) $response['data']['invoice']['checkoutUrl'];
        header('Location: ' . $checkoutUrl);
        exit;
    }

    /**
     * Refunds are processed directly through the OxPay Merchant Dashboard.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function credit($params)
    {
        return array(
            'error'  => true,
            'detail' => 'Crypto refunds must be issued from your OxPay Merchant Dashboard.',
        );
    }

    /**
     * Retrieve an OxPay invoice by invoiceCode.
     *
     * @param string $apiUrl
     * @param string $apiKey
     * @param string $invoiceCode
     * @return array{ok: bool, status: int, data: array<string, mixed>, error: string}
     */
    public static function getInvoice($apiUrl, $apiKey, $invoiceCode)
    {
        return self::apiRequest(
            $apiUrl,
            $apiKey,
            'GET',
            '/v1/pay/invoices/' . rawurlencode((string) $invoiceCode)
        );
    }

    /**
     * Execute an HTTP request against the OxPay REST API.
     *
     * @param string                    $apiUrl
     * @param string                    $apiKey
     * @param string                    $method
     * @param string                    $path
     * @param array<string, mixed>|null $payload
     * @return array{ok: bool, status: int, data: array<string, mixed>, error: string}
     */
    public static function apiRequest($apiUrl, $apiKey, $method, $path, $payload = null)
    {
        $baseUrl = rtrim(trim((string) $apiUrl), '/');
        if ($baseUrl === '') {
            $baseUrl = 'https://oxwallet.app';
        }

        $ch = curl_init($baseUrl . $path);
        if ($ch === false) {
            return array('ok' => false, 'status' => 0, 'data' => array(), 'error' => 'Failed to initialize cURL.');
        }

        $headers = array(
            'Accept: application/json',
            'X-OxPay-Key: ' . trim((string) $apiKey),
        );

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

        if (strtoupper($method) === 'POST') {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $body     = curl_exec($ch);
        $curlErr  = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            return array('ok' => false, 'status' => $httpCode, 'data' => array(), 'error' => 'cURL error: ' . $curlErr);
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            $decoded = array();
        }

        if ($httpCode < 200 || $httpCode >= 300 || empty($decoded['ok'])) {
            $err = !empty($decoded['error']) ? (string) $decoded['error'] : ('HTTP ' . $httpCode . ' returned by OxPay API.');
            return array('ok' => false, 'status' => $httpCode, 'data' => $decoded, 'error' => $err);
        }

        return array('ok' => true, 'status' => $httpCode, 'data' => $decoded, 'error' => '');
    }
}
