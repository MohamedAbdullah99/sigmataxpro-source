<?php
/**
 * Plugin Name: Sigma Submit Endpoint
 * Description: Custom REST endpoints: lead/demo submission, Store API helpers, Authorize.net sandbox config & test checkout.
 * Version:     1.2
 * Author:      Sigma Tax Pro
 */

/* ──────────────────────────────────────────────────────────────────────────────
 * 0.  Helpers
 * ──────────────────────────────────────────────────────────────────────────── */

/**
 * Read a credential from a PHP constant first, then from an environment
 * variable, then fall back to $default.  This keeps secrets out of the repo.
 */
if (!function_exists('sigma_cred')) {
function sigma_cred($constant_name, $default = '') {
    if (defined($constant_name) && constant($constant_name)) {
        return constant($constant_name);
    }
    $env = getenv($constant_name);
    if ($env !== false && $env !== '') {
        return $env;
    }
    return $default;
}
}

/**
 * Return the current Authorize.net CIM credit-card gateway settings option
 * name (filters are applied so this already reflects sandbox overrides).
 */
if (!function_exists('sigma_anet_cc_settings')) {
function sigma_anet_cc_settings() {
    return get_option('woocommerce_authorize_net_cim_credit_card_settings', []);
}
}

/* ──────────────────────────────────────────────────────────────────────────────
 * 1.  CORS  (allow cross-origin Store API calls from the headless frontend)
 *
 *     Headers are set at init for all requests; OPTIONS preflight is handled
 *     with a minimal (200) response + early exit so WordPress doesn't run
 *     the full REST stack.
 * ──────────────────────────────────────────────────────────────────────────── */

add_action('init', function () {
    try {
        $sigma_origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
        if (!$sigma_origin) {
            return;
        }
        header('Access-Control-Allow-Origin: ' . $sigma_origin);
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Cart-Token, Nonce, X-WP-Nonce, Authorization, X-WC-Store-API-Nonce');
        header('Access-Control-Allow-Credentials: false');
        header('Vary: Origin');

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            status_header(200);
            echo '';
            exit;
        }
    } catch (\Exception $e) {
        // If CORS headers crash (e.g. output already started), fail silently
        // so the rest of the request can still proceed.
    }
});

/* ──────────────────────────────────────────────────────────────────────────────
 * 2.  Sandbox overrides  (set these constants in wp-config.php for testing)
 * ──────────────────────────────────────────────────────────────────────────── */

if (sigma_cred('AUTHNET_SANDBOX_API_LOGIN_ID')) {
    add_filter('option_woocommerce_authorize_net_cim_credit_card_settings', function ($value) {
        if (!is_array($value)) {
            $value = [];
        }
        $value['api_login_id']              = sigma_cred('AUTHNET_SANDBOX_API_LOGIN_ID');
        $value['api_transaction_key']       = sigma_cred('AUTHNET_SANDBOX_TRANSACTION_KEY');
        $value['api_signature_key']         = sigma_cred('AUTHNET_SANDBOX_SIGNATURE_KEY');
        $value['test_api_login_id']         = sigma_cred('AUTHNET_SANDBOX_API_LOGIN_ID');
        $value['test_api_transaction_key']  = sigma_cred('AUTHNET_SANDBOX_TRANSACTION_KEY');
        $value['test_api_signature_key']    = sigma_cred('AUTHNET_SANDBOX_SIGNATURE_KEY');
        $value['environment']               = 'sandbox';
        $value['enabled']                   = 'yes';
        return $value;
    });

    // Also try the eCheck gateway if it exists
    add_filter('option_woocommerce_authorize_net_cim_echeck_settings', function ($value) {
        if (!is_array($value)) {
            $value = [];
        }
        $value['api_login_id']              = sigma_cred('AUTHNET_SANDBOX_API_LOGIN_ID');
        $value['api_transaction_key']       = sigma_cred('AUTHNET_SANDBOX_TRANSACTION_KEY');
        $value['api_signature_key']         = sigma_cred('AUTHNET_SANDBOX_SIGNATURE_KEY');
        $value['test_api_login_id']         = sigma_cred('AUTHNET_SANDBOX_API_LOGIN_ID');
        $value['test_api_transaction_key']  = sigma_cred('AUTHNET_SANDBOX_TRANSACTION_KEY');
        $value['test_api_signature_key']    = sigma_cred('AUTHNET_SANDBOX_SIGNATURE_KEY');
        $value['environment']               = 'sandbox';
        $value['enabled']                   = 'yes';
        return $value;
    });
}

/* ──────────────────────────────────────────────────────────────────────────────
 * 3.  Server-side reCAPTCHA enforcement on WooCommerce Store API checkout
 *
 *     WooCommerce Store API has a strict schema — top-level fields that are not
 *     registered in the schema are silently ignored.  We therefore register
 *     `recaptcha_token` under the official "Extend REST API" mechanism so it is
 *     accepted inside the `extensions` container (prefixed with `sigma-recaptcha`).
 *     The validation hook then reads from `extensions.sigma-recaptcha.recaptcha_token`
 *     and verifies the token against Google's siteverify API.
 *
 *     Refs:
 *       https://github.com/woocommerce/woocommerce/tree/trunk/plugins/woocommerce/src/StoreApi/docs/extend-rest-api.md
 * ──────────────────────────────────────────────────────────────────────────── */

add_action('woocommerce_blocks_loaded', function () {
    if (!class_exists('Automattic\WooCommerce\StoreApi\StoreApi')) {
        return;
    }
    try {
        $extend = Automattic\WooCommerce\StoreApi\StoreApi::container()->get('Automattic\WooCommerce\StoreApi\Schemas\ExtendSchema');
        $extend->register_endpoint_data([
            'endpoint'        => 'checkout',
            'namespace'       => 'sigma-recaptcha',
            'data_callback'   => function () { return []; },
            'schema_callback' => function () {
                return [
                    'recaptcha_token' => [
                        'description' => 'reCAPTCHA token (v3 invisible or v2 checkbox fallback)',
                        'type'        => 'string',
                        'context'     => ['view', 'edit'],
                        'required'    => true,
                    ],
                ];
            },

        ]);
    } catch (\Throwable $e) {
        // Version incompatibility — ExtendSchema may not support these params.
    }
});

/**
 * Google siteverify helper.
 *
 * Since the frontend now uses v2 checkbox exclusively, we verify tokens
 * with RECAPTCHA_V2_SECRET_KEY.  Falls back to RECAPTCHA_SECRET_KEY (v3)
 * for backward compatibility while the old key is being migrated.
 * On failure the error-codes from Google are logged via error_log() and
 * included in the WP_Error data so we can diagnose hostname mismatch,
 * invalid secret, timeout, etc.
 */
if (!function_exists('sigma_verify_recaptcha')) {
function sigma_verify_recaptcha($token) {
    $secret = sigma_cred('RECAPTCHA_V2_SECRET_KEY');
    if (empty($secret)) {
        $secret = sigma_cred('RECAPTCHA_SECRET_KEY');
    }
    if (empty($secret)) {
        return new WP_Error('sigma_recaptcha_no_secret', 'reCAPTCHA secret key is not configured on server.');
    }

    $resp = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', [
        'body' => [
            'secret'   => $secret,
            'response' => $token,
        ],
    ]);

    if (is_wp_error($resp)) {
        return new WP_Error('sigma_recaptcha_verify_failed', 'reCAPTCHA verification request failed: ' . $resp->get_error_message());
    }
    if (wp_remote_retrieve_response_code($resp) !== 200) {
        $http_code = wp_remote_retrieve_response_code($resp);
        return new WP_Error('sigma_recaptcha_http_error', "reCAPTCHA API returned HTTP {$http_code}.");
    }

    $body = json_decode(wp_remote_retrieve_body($resp), true);
    if (!is_array($body)) {
        return new WP_Error('sigma_recaptcha_parse_error', 'reCAPTCHA API returned non-JSON response.');
    }

    if (!empty($body['success'])) {
        return $body;
    }

    // ── Verification failed — log the full response for diagnosis ──
    $error_codes = isset($body['error-codes']) ? implode(', ', $body['error-codes']) : '(none)';
    $hostname    = isset($body['hostname']) ? $body['hostname'] : '(none)';
    $challenge   = isset($body['challenge_ts']) ? $body['challenge_ts'] : '(none)';

    error_log(sprintf(
        'sigma_recaptcha: verification FAILED — error-codes=[%s] hostname=%s challenge_ts=%s token_prefix=%s…',
        $error_codes,
        $hostname,
        $challenge,
        substr($token, 0, 12)
    ));

    return new WP_Error(
        'sigma_recaptcha_invalid_token',
        'reCAPTCHA verification failed. Please try again.',
        [
            'status'      => 400,
            'error-codes' => $body['error-codes'] ?? [],
        ]
    );
}
}

/**
 * Validate reCAPTCHA via the Store API checkout filter.
 *
 * Uses woocommerce_store_api_checkout_update_order_from_request which is the
 * dedicated Store API filter for modifying/validating checkout data before an
 * order is created.  On failure we throw a RouteException (which the Store API
 * properly converts to a clean 400 response with our error message).  On
 * success we simply return.
 *
 * We only run for the checkout ordering stage (not validation or payment).
 */
add_action('woocommerce_store_api_checkout_update_order_from_request', function ($order, $request) {
    try {
        $extensions = $request->get_param('extensions') ?? [];
        $recaptcha_token = $extensions['sigma-recaptcha']['recaptcha_token'] ?? '';

        if (empty($recaptcha_token)) {
            $raw_body = json_decode($request->get_body(), true);
            if (is_array($raw_body)) {
                $recaptcha_token = $raw_body['extensions']['sigma-recaptcha']['recaptcha_token'] ?? '';
            }
        }

        if (empty($recaptcha_token)) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                'sigma_recaptcha_missing',
                'Please complete the reCAPTCHA to verify that you are not a robot.',
                400
            );
        }

        $verify = sigma_verify_recaptcha($recaptcha_token);
        if (is_wp_error($verify)) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                'sigma_recaptcha_invalid',
                $verify->get_error_message(),
                400
            );
        }
    } catch (\Automattic\WooCommerce\StoreApi\Exceptions\RouteException $e) {
        throw $e;
    } catch (\Throwable $e) {
        error_log('sigma_storeapi_exception: ' . $e->getMessage());
        throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
            'sigma_recaptcha_error',
            'reCAPTCHA verification error. Please try again.',
            400
        );
    }
}, 10, 2);

/* ──────────────────────────────────────────────────────────────────────────────
 * 4.  Registered REST routes
 * ──────────────────────────────────────────────────────────────────────────── */

add_action('rest_api_init', function () {

    /* ─── Existing endpoints ─── */
    register_rest_route('sigma/v1', '/submit-lead', [
        'methods'             => 'POST',
        'callback'            => 'sigma_handle_submit_lead',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('sigma/v1', '/submit-demo', [
        'methods'             => 'POST',
        'callback'            => 'sigma_handle_submit_demo',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('sigma/v1', '/store-nonce', [
        'methods'             => 'GET',
        'callback'            => 'sigma_handle_store_nonce',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('sigma/v1', '/stripe-public-key', [
        'methods'             => 'GET',
        'callback'            => 'sigma_handle_stripe_public_key',
        'permission_callback' => '__return_true',
    ]);

    /* ─── Authorize.net gateway debug / public config ─── */
    register_rest_route('sigma/v1', '/anet-debug', [
        'methods'             => 'GET',
        'callback'            => 'sigma_handle_anet_debug',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('sigma/v1', '/anet-public-config', [
        'methods'             => 'GET',
        'callback'            => 'sigma_handle_anet_public_config',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('sigma/v1', '/payment-gateways-debug', [
        'methods'             => 'GET',
        'callback'            => 'sigma_handle_payment_gateways_debug',
        'permission_callback' => '__return_true',
    ]);

    /* ─── Debug sandbox env ─── */
    register_rest_route('sigma/v1', '/anet-env-debug', [
        'methods'             => 'GET',
        'callback'            => 'sigma_handle_anet_env_debug',
        'permission_callback' => '__return_true',
    ]);

    /* ─── Test checkout (locked to admin) ─── */
    register_rest_route('sigma/v1', '/anet-test-cc', [
        'methods'             => 'POST',
        'callback'            => 'sigma_handle_anet_test_cc',
        'permission_callback' => function () { return current_user_can('manage_options'); },
    ]);
    register_rest_route('sigma/v1', '/anet-test-echeck', [
        'methods'             => 'POST',
        'callback'            => 'sigma_handle_anet_test_echeck',
        'permission_callback' => function () { return current_user_can('manage_options'); },
    ]);
});

/* ──────────────────────────────────────────────────────────────────────────────
 * 4.  Authorize.net public config (safe to expose to the browser)
 * ──────────────────────────────────────────────────────────────────────────── */

if (!function_exists('sigma_handle_anet_public_config')) {
function sigma_handle_anet_public_config(WP_REST_Request $request) {
    $s = sigma_anet_cc_settings();
    if (!is_array($s)) {
        $s = [];
    }
    $env       = $s['environment'] ?? 'test';
    $isSandbox = $env === 'sandbox';
    return new WP_REST_Response([
        'apiLoginId'  => $s['api_login_id'] ?? '',
        'enabled'     => ($s['enabled'] ?? 'no') === 'yes',
        'environment' => $env,
        'formType'    => $s['form_type'] ?? 'inline',
        'testMode'    => $isSandbox,
        'usesSandbox' => $isSandbox,
    ], 200);
}
}

/* ──────────────────────────────────────────────────────────────────────────────
 * 4b.  Debug: show what constants / env vars are set (masks secrets)
 * ──────────────────────────────────────────────────────────────────────────── */

if (!function_exists('sigma_handle_anet_env_debug')) {
function sigma_handle_anet_env_debug(WP_REST_Request $request) {
    $vars = [
        'AUTHNET_SANDBOX_API_LOGIN_ID',
        'AUTHNET_SANDBOX_TRANSACTION_KEY',
        'AUTHNET_SANDBOX_SIGNATURE_KEY',
    ];
    $result = [];
    foreach ($vars as $name) {
        $const_val = defined($name) ? constant($name) : null;
        $env_val   = getenv($name);
        $env_val   = ($env_val === false) ? null : $env_val;
        $effective = sigma_cred($name, '');
        $result[$name] = [
            'constant_defined' => defined($name),
            'env_var_found'    => getenv($name) !== false,
            'effective_value'  => $effective ? substr($effective, 0, 4) . '…' : '(empty)',
        ];
    }
    // Also show the current filtered settings values (masked)
    $s = sigma_anet_cc_settings();
    $result['gateway_settings'] = [
        'api_login_id(partial)' => substr($s['api_login_id'] ?? '', 0, 4) . '…',
        'environment'           => $s['environment'] ?? '?',
        'enabled'               => $s['enabled'] ?? '?',
        'form_type'             => $s['form_type'] ?? '?',
        'option_in_db'          => get_option('woocommerce_authorize_net_cim_credit_card_settings', [])['api_login_id'] ?? '(not set in DB)',
    ];
    return new WP_REST_Response($result, 200);
}
}

/* ──────────────────────────────────────────────────────────────────────────────
 * 5.  Authorize.net test checkout endpoint  (admin only)
 *
 *     POST /wp-json/sigma/v1/anet-test-cc
 *     {
 *       "card_number": "4111111111111111",
 *       "expiry":      "12/27",
 *       "cvv":         "123",
 *       "product_id":  17418,
 *       "quantity":    1
 *     }
 *
 *     Steps:
 *       1. Create customer profile + payment profile in Authorize.net (sandbox)
 *       2. Run an authCaptureTransaction to validate the card
 *       3. If approved, create a WooCommerce order and mark it paid
 *       4. If declined, return the decline reason (no order created)
 * ──────────────────────────────────────────────────────────────────────────── */

if (!function_exists('sigma_handle_anet_test_cc')) {
function sigma_handle_anet_test_cc(WP_REST_Request $request) {
    $card_number = $request->get_param('card_number');
    $expiry      = $request->get_param('expiry');   // MM/YY
    $cvv         = $request->get_param('cvv');
    $product_id  = (int) ($request->get_param('product_id') ?: 17418);
    $quantity    = (int) ($request->get_param('quantity') ?: 1);

    if (!$card_number || !$expiry || !$cvv) {
        return new WP_REST_Response(['error' => 'Required: card_number, expiry (MM/YY), cvv'], 400);
    }

    /* ── Parse expiry ── */
    $parts     = explode('/', str_replace(' ', '', $expiry));
    $exp_month = str_pad($parts[0] ?? '', 2, '0', STR_PAD_LEFT);
    $exp_year  = $parts[1] ?? '';
    if (strlen($exp_year) === 2) {
        $exp_year = '20' . $exp_year;
    }
    $exp_date = $exp_year . '-' . $exp_month;

    /* ── Read gateway credentials (already overridden to sandbox if env vars set) ── */
    $s            = sigma_anet_cc_settings();
    $api_login_id = $s['api_login_id'] ?? '';
    $api_txn_key  = $s['api_transaction_key'] ?? '';

    if (!$api_login_id || !$api_txn_key) {
        return new WP_REST_Response(['error' => 'Authorize.net gateway credentials not configured'], 500);
    }

    $is_sandbox = ($s['environment'] ?? '') === 'sandbox';
    $api_url    = $is_sandbox
        ? 'https://apitest.authorize.net/xml/v1/request.api'
        : 'https://api.authorize.net/xml/v1/request.api';

    $auth = [
        'name'           => $api_login_id,
        'transactionKey' => $api_txn_key,
    ];

    /* ════════════════════════════════════════════════════════════════════════
       Step 1 — createCustomerProfileRequest (profile + payment in one call)
       ════════════════════════════════════════════════════════════════════════ */

    $profile_payload = [
        'createCustomerProfileRequest' => array_merge(
            ['merchantAuthentication' => $auth],
            [
                'profile' => [
                    'description'      => 'Sigma test — ' . gmdate('Y-m-d H:i:s'),
                    'email'            => 'test-' . uniqid() . '@sigmataxpro.com',
                    'paymentProfiles'  => [
                        'customerType' => 'individual',
                        'payment'      => [
                            'creditCard' => [
                                'cardNumber'     => $card_number,
                                'expirationDate' => $exp_date,
                            ],
                        ],
                    ],
                ],
                'validationMode' => 'testMode',
            ]
        ),
    ];

    $profile_resp = sigma_anet_api_call($api_url, $profile_payload);

    if (is_wp_error($profile_resp)) {
        return new WP_REST_Response([
            'error'   => 'Authorize.net profile creation failed',
            'details' => $profile_resp->get_error_message(),
            'step'    => 'createCustomerProfile',
        ], 502);
    }

    $customer_profile_id    = $profile_resp['customerProfileId'] ?? '';
    $payment_profile_list   = $profile_resp['customerPaymentProfileIdList'] ?? [];
    $payment_profile_id     = is_array($payment_profile_list)
        ? (isset($payment_profile_list[0]) ? $payment_profile_list[0] : '')
        : $payment_profile_list;

    if (!$customer_profile_id || !$payment_profile_id) {
        return new WP_REST_Response([
            'error'  => 'Authorize.net returned empty profile IDs',
            'raw'    => $profile_resp,
        ], 502);
    }

    /* ════════════════════════════════════════════════════════════════════════
       Step 2 — charge the payment profile (authCaptureTransaction)
       ════════════════════════════════════════════════════════════════════════ */

    $product   = wc_get_product($product_id);
    $amount    = $product ? floatval($product->get_price()) * $quantity : 4.95;

    $charge_payload = [
        'createTransactionRequest' => array_merge(
            ['merchantAuthentication' => $auth],
            [
                'transactionRequest' => [
                    'transactionType' => 'authCaptureTransaction',
                    'amount'          => number_format($amount, 2, '.', ''),
                    'profile'         => [
                        'customerProfileId'  => $customer_profile_id,
                        'paymentProfile'     => [
                            'paymentProfileId' => $payment_profile_id,
                        ],
                    ],
                ],
            ]
        ),
    ];

    $charge_resp = sigma_anet_api_call($api_url, $charge_payload);

    if (is_wp_error($charge_resp)) {
        return new WP_REST_Response([
            'error'       => 'Authorize.net charge failed',
            'details'     => $charge_resp->get_error_message(),
            'step'        => 'createTransaction',
            'customer_profile_id' => $customer_profile_id,
            'payment_profile_id'  => $payment_profile_id,
        ], 502);
    }

    $txn_response  = $charge_resp['transactionResponse'] ?? [];
    $response_code = $txn_response['responseCode'] ?? '0';
    $txn_id        = $txn_response['transId'] ?? '';
    $auth_code     = $txn_response['authCode'] ?? '';
    $msg           = $txn_response['messages'][0]['description'] ?? '';

    /* ── Response codes: 1 = Approved, 2 = Declined, 3 = Error, 4 = Held ── */
    $approved = ($response_code === '1');

    if (!$approved) {
        return new WP_REST_Response([
            'success'    => false,
            'approved'   => false,
            'response_code' => $response_code,
            'message'    => $msg ?: 'Transaction declined',
            'auth_code'  => $auth_code,
            'transaction_id' => $txn_id,
            'customer_profile_id' => $customer_profile_id,
            'payment_profile_id'  => $payment_profile_id,
        ], 200);
    }

    /* ════════════════════════════════════════════════════════════════════════
       Step 3 — create WooCommerce order and mark it paid
       ════════════════════════════════════════════════════════════════════════ */

    $order = wc_create_order();
    $order->add_product($product, $quantity);

    $address = [
        'first_name' => 'Test',
        'last_name'  => 'Customer',
        'address_1'  => '123 Test St',
        'city'       => 'Miami',
        'state'      => 'FL',
        'postcode'   => '33101',
        'country'    => 'US',
        'email'      => 'test-' . uniqid() . '@example.com',
        'phone'      => '3055551234',
    ];
    $order->set_address($address, 'billing');

    $order->set_payment_method('authorize_net_cim_credit_card');
    $order->set_payment_method_title('Credit Card (Test)');
    $order->calculate_totals();

    // Store the Authorize.net profile IDs as meta (so the admin can look them up)
    $order->update_meta_data('_sigma_test_order', 'yes');
    $order->update_meta_data('_sigma_anet_customer_profile_id', $customer_profile_id);
    $order->update_meta_data('_sigma_anet_payment_profile_id', $payment_profile_id);
    $order->save();

    // Mark the order as completed / paid
    $order->payment_complete($txn_id);
    $order->add_order_note(
        sprintf('Sigma test CC payment — approved. Auth.net trans ID: %s, Auth code: %s, Profile: %s/%s',
            $txn_id, $auth_code, $customer_profile_id, $payment_profile_id)
    );
    $order->save();

    return new WP_REST_Response([
        'success'      => true,
        'approved'     => true,
        'order_id'     => $order->get_id(),
        'order_number' => $order->get_order_number(),
        'transaction_id' => $txn_id,
        'auth_code'    => $auth_code,
        'amount'       => $amount,
        'message'      => 'Payment approved, order created.',
        'customer_profile_id' => $customer_profile_id,
        'payment_profile_id'  => $payment_profile_id,
        'card_last4'   => substr($card_number, -4),
    ], 201);
}
}

/* ──────────────────────────────────────────────────────────────────────────────
 * 5b.  eCheck test checkout  (same flow as CC but with bank account)
 *
 *      POST /wp-json/sigma/v1/anet-test-echeck
 *      {
 *        "routing_number": "011000015",
 *        "account_number": "123456789",
 *        "name_on_account": "Test Customer",
 *        "account_type": "checking",
 *        "echeck_type": "WEB",
 *        "product_id": 17418,
 *        "quantity": 1
 *      }
 * ──────────────────────────────────────────────────────────────────────────── */

if (!function_exists('sigma_handle_anet_test_echeck')) {
function sigma_handle_anet_test_echeck(WP_REST_Request $request) {
    $routing       = $request->get_param('routing_number');
    $account       = $request->get_param('account_number');
    $name_on_acct  = $request->get_param('name_on_account') ?: 'Test Customer';
    $acct_type     = $request->get_param('account_type') ?: 'checking';
    $echeck_type   = $request->get_param('echeck_type') ?: 'WEB';
    $product_id    = (int) ($request->get_param('product_id') ?: 17418);
    $quantity      = (int) ($request->get_param('quantity') ?: 1);

    if (!$routing || !$account) {
        return new WP_REST_Response(['error' => 'Required: routing_number, account_number'], 400);
    }

    /* ── Read gateway credentials ── */
    $s            = sigma_anet_cc_settings();
    $api_login_id = $s['api_login_id'] ?? '';
    $api_txn_key  = $s['api_transaction_key'] ?? '';

    if (!$api_login_id || !$api_txn_key) {
        return new WP_REST_Response(['error' => 'Gateway credentials not configured'], 500);
    }

    $is_sandbox = ($s['environment'] ?? '') === 'sandbox';
    $api_url    = $is_sandbox
        ? 'https://apitest.authorize.net/xml/v1/request.api'
        : 'https://api.authorize.net/xml/v1/request.api';

    $auth = ['name' => $api_login_id, 'transactionKey' => $api_txn_key];

    /* ── Step 1 — create CustomerProfile + bank PaymentProfile ── */
    $profile_payload = [
        'createCustomerProfileRequest' => array_merge(
            ['merchantAuthentication' => $auth],
            [
                'profile' => [
                    'description'      => 'Sigma eCheck test — ' . gmdate('Y-m-d H:i:s'),
                    'email'            => 'test-echeck-' . uniqid() . '@sigmataxpro.com',
                    'paymentProfiles'  => [
                        'customerType' => 'individual',
                        'payment'      => [
                            'bankAccount' => [
                                'accountType'   => $acct_type,
                                'routingNumber' => $routing,
                                'accountNumber' => $account,
                                'nameOnAccount' => $name_on_acct,
                                'echeckType'    => $echeck_type,
                            ],
                        ],
                    ],
                ],
                'validationMode' => 'testMode',
            ]
        ),
    ];

    $profile_resp = sigma_anet_api_call($api_url, $profile_payload);
    if (is_wp_error($profile_resp)) {
        return new WP_REST_Response([
            'error'   => 'Authorize.net profile creation failed',
            'details' => $profile_resp->get_error_message(),
            'step'    => 'createCustomerProfile',
        ], 502);
    }

    $customer_profile_id    = $profile_resp['customerProfileId'] ?? '';
    $payment_profile_list   = $profile_resp['customerPaymentProfileIdList'] ?? [];
    $payment_profile_id     = is_array($payment_profile_list)
        ? (isset($payment_profile_list[0]) ? $payment_profile_list[0] : '')
        : $payment_profile_list;

    if (!$customer_profile_id || !$payment_profile_id) {
        return new WP_REST_Response(['error' => 'Empty profile IDs', 'raw' => $profile_resp], 502);
    }

    /* ── Step 2 — charge (auth + capture) ── */
    $product = wc_get_product($product_id);
    $amount  = $product ? floatval($product->get_price()) * $quantity : 4.95;

    $charge_payload = [
        'createTransactionRequest' => array_merge(
            ['merchantAuthentication' => $auth],
            [
                'transactionRequest' => [
                    'transactionType' => 'authCaptureTransaction',
                    'amount'          => number_format($amount, 2, '.', ''),
                    'profile'         => [
                        'customerProfileId'  => $customer_profile_id,
                        'paymentProfile'     => [
                            'paymentProfileId' => $payment_profile_id,
                        ],
                    ],
                ],
            ]
        ),
    ];

    $charge_resp = sigma_anet_api_call($api_url, $charge_payload);
    if (is_wp_error($charge_resp)) {
        return new WP_REST_Response([
            'error'       => 'Authorize.net eCheck charge failed',
            'details'     => $charge_resp->get_error_message(),
            'customer_profile_id' => $customer_profile_id,
            'payment_profile_id'  => $payment_profile_id,
        ], 502);
    }

    $txn_response  = $charge_resp['transactionResponse'] ?? [];
    $response_code = $txn_response['responseCode'] ?? '0';
    $txn_id        = $txn_response['transId'] ?? '';
    $auth_code     = $txn_response['authCode'] ?? '';
    $msg           = $txn_response['messages'][0]['description'] ?? '';

    $approved = ($response_code === '1');
    if (!$approved) {
        return new WP_REST_Response([
            'success'    => false,
            'approved'   => false,
            'response_code' => $response_code,
            'message'    => $msg ?: 'eCheck transaction declined',
        ], 200);
    }

    /* ── Step 3 — create WooCommerce order ── */
    $order = wc_create_order();
    $order->add_product($product, $quantity);
    $order->set_address([
        'first_name' => 'Test', 'last_name' => 'Customer',
        'address_1' => '123 Test St', 'city' => 'Miami',
        'state' => 'FL', 'postcode' => '33101', 'country' => 'US',
        'email' => 'test-echeck-' . uniqid() . '@example.com', 'phone' => '3055551234',
    ], 'billing');
    $order->set_payment_method('authorize_net_cim_echeck');
    $order->set_payment_method_title('eCheck (Test)');
    $order->calculate_totals();
    $order->update_meta_data('_sigma_test_order', 'yes');
    $order->update_meta_data('_sigma_anet_customer_profile_id', $customer_profile_id);
    $order->update_meta_data('_sigma_anet_payment_profile_id', $payment_profile_id);
    $order->save();
    $order->payment_complete($txn_id);
    $order->add_order_note(sprintf(
        'Sigma test eCheck — approved. Trans ID: %s, Auth: %s, Profile: %s/%s',
        $txn_id, $auth_code, $customer_profile_id, $payment_profile_id
    ));
    $order->save();

    return new WP_REST_Response([
        'success'      => true,
        'approved'     => true,
        'order_id'     => $order->get_id(),
        'order_number' => $order->get_order_number(),
        'transaction_id' => $txn_id,
        'auth_code'    => $auth_code,
        'amount'       => $amount,
        'message'      => 'eCheck approved, order created.',
    ], 201);
}
}

/* ──────────────────────────────────────────────────────────────────────────────
 * 6.  Authorize.net JSON API caller
 * ──────────────────────────────────────────────────────────────────────────── */

if (!function_exists('sigma_anet_api_call')) {
function sigma_anet_api_call($api_url, $payload) {
    $response = wp_remote_post($api_url, [
        'headers'  => ['Content-Type' => 'application/json'],
        'body'     => wp_json_encode($payload),
        'timeout'  => 30,
        'compress' => true,
    ]);

    if (is_wp_error($response)) {
        return $response;
    }

    $http_code = wp_remote_retrieve_response_code($response);
    $body      = wp_remote_retrieve_body($response);

    // Strip UTF-8 BOM that Authorize.net sometimes prepends
    $body = preg_replace('/^\xEF\xBB\xBF/', '', $body);

    if ($http_code >= 400) {
        return new WP_Error(
            'anet_http_error',
            sprintf('HTTP %d — %s', $http_code, substr($body, 0, 500))
        );
    }

    $data = json_decode($body, true);

    if (!is_array($data)) {
        return new WP_Error(
            'anet_parse_error',
            sprintf('Non-JSON response (HTTP %d): %s', $http_code, substr($body, 0, 500))
        );
    }

    $messages = $data['messages'] ?? [];
    $result_code = $messages['resultCode'] ?? '';

    if ($result_code !== 'Ok') {
        $msg_text = $messages['message'][0]['text'] ?? 'Unknown error';
        $msg_code = $messages['message'][0]['code'] ?? '';
        return new WP_Error('anet_error', "[$msg_code] $msg_text");
    }

    return $data;
}
}

/* ──────────────────────────────────────────────────────────────────────────────
 * 7.  Diagnostic:  raw list of Authorize.net setting keys (values masked)
 * ──────────────────────────────────────────────────────────────────────────── */

if (!function_exists('sigma_handle_anet_debug')) {
function sigma_handle_anet_debug(WP_REST_Request $request) {
    $candidates = [
        'woocommerce_authorize_net_cim_settings',
        'woocommerce_authorize_net_settings',
        'woocommerce_authorizenet_settings',
        'woocommerce_authorize_net_cim_credit_card_settings',
        'woocommerce_authorize_net_cim_echeck_settings',
    ];
    $out = [];
    foreach ($candidates as $o) {
        $s = get_option($o);
        if (is_array($s)) {
            $out[$o] = array_keys($s);
        }
    }
    return new WP_REST_Response($out, 200);
}
}

/* ──────────────────────────────────────────────────────────────────────────────
 * 8.  Diagnostic:  list all payment gateways with is_available() status
 * ──────────────────────────────────────────────────────────────────────────── */

if (!function_exists('sigma_handle_payment_gateways_debug')) {
function sigma_handle_payment_gateways_debug(WP_REST_Request $request) {
    $gateways = WC()->payment_gateways()->payment_gateways();
    $out = [];
    foreach ($gateways as $id => $gw) {
        $entry = [
            'id'           => $id,
            'enabled'      => $gw->enabled,
            'title'        => $gw->title,
            'available'    => $gw->is_available(),
            'supports'     => $gw->supports,
            'method_title' => $gw->method_title,
        ];
        if ($gw->has_fields()) {
            $entry['has_fields'] = true;
        }
        if (strpos($id, 'authorize_net_cim') !== false) {
            $entry['form_type']   = $gw->get_option('form_type');
            $entry['environment'] = $gw->get_option('environment');
        }
        $out[$id] = $entry;
    }
    return new WP_REST_Response($out, 200);
}
}

/* ──────────────────────────────────────────────────────────────────────────────
 * 9.  Store nonce  (used by the headless frontend)
 * ──────────────────────────────────────────────────────────────────────────── */

if (!function_exists('sigma_handle_store_nonce')) {
function sigma_handle_store_nonce(WP_REST_Request $request) {
    return new WP_REST_Response([
        'nonce' => wp_create_nonce('wc_store_api'),
    ], 200);
}
}

/* ──────────────────────────────────────────────────────────────────────────────
 * 10. Stripe public key  (legacy — kept for reference)
 * ──────────────────────────────────────────────────────────────────────────── */

if (!function_exists('sigma_handle_stripe_public_key')) {
function sigma_handle_stripe_public_key(WP_REST_Request $request) {
    $key = '';
    if (function_exists('wc_stripe_get_publishable_key')) {
        $key = wc_stripe_get_publishable_key();
    } else {
        $settings = get_option('woocommerce_stripe_settings', []);
        if (is_array($settings)) {
            $key = $settings['publishable_key'] ?? '';
        }
    }
    return new WP_REST_Response([
        'publishableKey' => $key,
    ], 200);
}
}

/* ════════════════════════════════════════════════════════════════════════════════
   Everything below is preserved from v1.1 — Form 15 / Lead submission handlers
   ════════════════════════════════════════════════════════════════════════════════ */

if (!function_exists('sigma_handle_submit_lead')) {
function sigma_handle_submit_lead(WP_REST_Request $request) {
    $params = $request->get_json_params();
    $form_id = 21;

    $firstName = trim($params['firstName'] ?? '');
    $lastName  = trim($params['lastName'] ?? '');
    $company   = trim($params['company'] ?? '');
    $email     = trim($params['email'] ?? '');
    $phone     = trim($params['phone'] ?? '');

    if (empty($firstName) || empty($lastName) || empty($email) || empty($phone)) {
        return new WP_REST_Response(['ok' => false, 'message' => 'Please fill in your name, email, and phone.'], 400);
    }

    $entry = [
        'input_6.3' => $firstName,
        'input_6.6' => $lastName,
        'input_5'   => $company,
        'input_7'   => $email,
        'input_8'   => $phone,
    ];

    $result = GFAPI::submit_form($form_id, $entry);

    if (!is_wp_error($result) && !empty($result['is_valid'])) {
        $entry_id = !empty($result['entry_id']) ? (int) $result['entry_id'] : 0;

        $email_field_id = 7;
        $search = [
            'field_filters' => [
                ['key' => $email_field_id, 'value' => $email],
            ],
        ];
        $existing = GFAPI::get_entries($form_id, $search);
        $is_duplicate = count($existing) > 1;

        return new WP_REST_Response([
            'ok'        => true,
            'duplicate' => $is_duplicate,
            'entry_id'  => $entry_id,
        ], 200);
    }

    if (is_wp_error($result)) {
        return new WP_REST_Response([
            'ok'      => false,
            'message' => $result->get_error_message(),
        ], 502);
    }

    if (!empty($result['validation_messages'])) {
        $messages = $result['validation_messages'];
        $first = reset($messages);
        return new WP_REST_Response([
            'ok'      => false,
            'message' => $first ?: 'Please check your entries.',
        ], 400);
    }

    return new WP_REST_Response([
        'ok'      => false,
        'message' => $result['message'] ?? 'Submission failed.',
    ], 502);
}
}

if (!function_exists('sigma_handle_submit_demo')) {
function sigma_handle_submit_demo(WP_REST_Request $request) {
    $params = $request->get_json_params();
    $form_id = 15;

    $firstName = trim($params['firstName'] ?? '');
    $lastName  = trim($params['lastName'] ?? '');
    $company   = trim($params['company'] ?? '');
    $email     = trim($params['email'] ?? '');
    $phone     = trim($params['phone'] ?? '');
    $pageName  = trim($params['pageName'] ?? '');

    if (empty($firstName) || empty($lastName) || empty($email) || empty($phone) || empty($pageName)) {
        return new WP_REST_Response(['ok' => false, 'message' => 'Please fill in your name, email, phone, and page name.'], 400);
    }

    // reCAPTCHA verification
    $recaptcha_token = $params['recaptcha_token'] ?? '';
    if (empty($recaptcha_token)) {
        return new WP_REST_Response(['ok' => false, 'message' => 'Please complete the reCAPTCHA verification.'], 400);
    }
    $verify = sigma_verify_recaptcha($recaptcha_token);
    if (is_wp_error($verify)) {
        return new WP_REST_Response(['ok' => false, 'message' => $verify->get_error_message()], 400);
    }

    $entry = [
        'input_1'  => $firstName,
        'input_3'  => $lastName,
        'input_5'  => $company,
        'input_2'  => $email,
        'input_4'  => $phone,
        'input_7'  => $pageName,
        'input_23' => trim($params['utm_source'] ?? ''),
        'input_24' => trim($params['utm_medium'] ?? ''),
        'input_25' => trim($params['utm_campaign'] ?? ''),
        'input_26' => trim($params['utm_term'] ?? ''),
        'input_27' => trim($params['utm_content'] ?? ''),
        'input_11' => trim($params['gclid'] ?? ''),
        'input_20' => trim($params['ga_client_id'] ?? ''),
        'input_19' => trim($params['ga_session_id'] ?? ''),
        'input_8'  => trim($params['lead_source'] ?? ''),
        'input_9'  => trim($params['ppc_source'] ?? ''),
        'input_10' => trim($params['ppc_keyword'] ?? ''),
        'input_16' => trim($params['xxTrustedFormCertUrl'] ?? ''),
    ];

    add_filter('gform_field_validation_15_6', '__return_true');
    add_filter('gform_pre_validation_15', function ($form) {
        if (!is_array($form) || empty($form['fields'])) {
            return $form;
        }
        foreach ($form['fields'] as $i => $field) {
            if (isset($field->type) && $field->type === 'captcha') {
                unset($form['fields'][$i]);
            }
        }
        $form['fields'] = array_values($form['fields']);
        return $form;
    });

    $result = GFAPI::submit_form($form_id, $entry);

    remove_filter('gform_field_validation_15_6', '__return_true');

    if (!is_wp_error($result) && !empty($result['is_valid'])) {
        $entry_id = !empty($result['entry_id']) ? (int) $result['entry_id'] : 0;
        return new WP_REST_Response([
            'ok'       => true,
            'entry_id' => $entry_id,
        ], 200);
    }

    if (is_wp_error($result)) {
        return new WP_REST_Response([
            'ok'      => false,
            'message' => $result->get_error_message(),
        ], 502);
    }

    if (!empty($result['validation_messages'])) {
        $messages = $result['validation_messages'];
        $first = reset($messages);
        return new WP_REST_Response([
            'ok'      => false,
            'message' => $first ?: 'Please check your entries.',
        ], 400);
    }

    return new WP_REST_Response([
        'ok'      => false,
        'message' => $result['message'] ?? 'Submission failed.',
    ], 502);
}
}
