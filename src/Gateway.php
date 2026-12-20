<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce;

use Vorgio\WooCommerce\Checkout\CheckoutHandler;
use Vorgio\WooCommerce\Checkout\OrderTaxRate;
use Vorgio\WooCommerce\Support\SdkFactory;
use WC_Cart;
use WC_Order;
use WC_Payment_Gateway;

/**
 * "Pay by invoice (Vorgio)" — a WC_Payment_Gateway that collects merchant
 * configuration (token, webhook secret, fulfilment trigger, default
 * language, optional sender override) and issues the Vorgio invoice in
 * {@see self::process_payment()} through {@see CheckoutHandler}.
 */
class Gateway extends WC_Payment_Gateway
{
    public const ID = 'vorgio';

    public const TRIGGER_INVOICE_SENT = 'invoice.sent';
    public const TRIGGER_INVOICE_PAID = 'invoice.paid';

    /** The one currency Vorgio issues invoices in. */
    public const CURRENCY = 'EUR';

    /** The WooCommerce features the gateway supports, in both checkouts. */
    public const SUPPORTS = ['products'];

    public function __construct()
    {
        $this->id = self::ID;
        $this->method_title = __('Pay by invoice (Vorgio)', 'vorgio-for-woocommerce');
        $this->method_description = __('Issue a Vorgio invoice on checkout and email it to the customer. The order is held until Vorgio confirms the invoice was sent (and optionally paid).', 'vorgio-for-woocommerce');
        $this->has_fields = false;
        $this->supports = self::SUPPORTS;

        $this->init_form_fields();
        $this->init_settings();

        $this->title = (string) $this->get_option('title');
        $this->description = (string) $this->get_option('description');

        add_action('woocommerce_update_options_payment_gateways_'.$this->id, [$this, 'process_admin_options']);
    }

    /**
     * The checkout title until the merchant saves one; also what the block
     * checkout shows while the stored settings carry none.
     */
    public static function defaultTitle(): string
    {
        return __('Pay by invoice', 'vorgio-for-woocommerce');
    }

    /**
     * The checkout description until the merchant saves one; also what the
     * block checkout shows while the stored settings carry none.
     */
    public static function defaultDescription(): string
    {
        return __('You will receive an invoice by email after placing the order. Pay by bank transfer within the period stated on the invoice.', 'vorgio-for-woocommerce');
    }

    public function init_form_fields(): void
    {
        $this->form_fields = [
            'enabled' => [
                'title' => __('Enable / Disable', 'vorgio-for-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Enable Pay by invoice (Vorgio)', 'vorgio-for-woocommerce'),
                'default' => 'no',
            ],
            'title' => [
                'title' => __('Title', 'vorgio-for-woocommerce'),
                'type' => 'text',
                'description' => __('Shown to the customer at checkout.', 'vorgio-for-woocommerce'),
                'default' => self::defaultTitle(),
                'desc_tip' => true,
            ],
            'description' => [
                'title' => __('Description', 'vorgio-for-woocommerce'),
                'type' => 'textarea',
                'description' => __('Shown to the customer at checkout, under the title.', 'vorgio-for-woocommerce'),
                'default' => self::defaultDescription(),
                'desc_tip' => true,
            ],
            'api_token' => [
                'title' => __('Vorgio API token', 'vorgio-for-woocommerce'),
                'type' => 'password',
                'description' => __('Create a token in Vorgio with the Payment-provider integration preset (act_…).', 'vorgio-for-woocommerce'),
                'default' => '',
                // A browser must not autofill a saved login password into the empty field.
                'custom_attributes' => ['autocomplete' => 'new-password'],
                'desc_tip' => true,
            ],
            'api_base_url' => [
                'title' => __('Vorgio base URL', 'vorgio-for-woocommerce'),
                'type' => 'text',
                'description' => __('Change only for testing against another Vorgio instance.', 'vorgio-for-woocommerce'),
                'default' => SdkFactory::DEFAULT_BASE_URL,
                'desc_tip' => true,
            ],
            'webhook_secret' => [
                'title' => __('Webhook secret', 'vorgio-for-woocommerce'),
                'type' => 'password',
                'description' => __('The secret shown once when you registered the webhook in Vorgio. Store it carefully — it cannot be retrieved later.', 'vorgio-for-woocommerce'),
                'default' => '',
                // A browser must not autofill a saved login password into the empty field.
                'custom_attributes' => ['autocomplete' => 'new-password'],
                'desc_tip' => true,
            ],
            'fulfilment_trigger' => [
                'title' => __('Fulfilment trigger', 'vorgio-for-woocommerce'),
                'type' => 'select',
                'description' => __('When to mark the order as ready to ship.', 'vorgio-for-woocommerce'),
                'default' => self::TRIGGER_INVOICE_SENT,
                'desc_tip' => true,
                'options' => [
                    self::TRIGGER_INVOICE_SENT => __('On invoice sent (trust pay-by-invoice)', 'vorgio-for-woocommerce'),
                    self::TRIGGER_INVOICE_PAID => __('On invoice paid (wait for payment)', 'vorgio-for-woocommerce'),
                ],
            ],
            'order_status_after_trigger' => [
                'title' => __('Status after trigger', 'vorgio-for-woocommerce'),
                'type' => 'select',
                'description' => __('WooCommerce order status to set when the trigger fires.', 'vorgio-for-woocommerce'),
                'default' => 'processing',
                'desc_tip' => true,
                'options' => [
                    'processing' => __('Processing', 'vorgio-for-woocommerce'),
                    'completed' => __('Completed', 'vorgio-for-woocommerce'),
                ],
            ],
            'default_language' => [
                'title' => __('Default invoice language', 'vorgio-for-woocommerce'),
                'type' => 'select',
                'description' => __('Used when WooCommerce does not provide a customer locale.', 'vorgio-for-woocommerce'),
                'default' => 'de',
                'desc_tip' => true,
                'options' => [
                    'de' => __('German', 'vorgio-for-woocommerce'),
                    'en' => __('English', 'vorgio-for-woocommerce'),
                ],
            ],
            'sender_override' => [
                'title' => __('Sender name override', 'vorgio-for-woocommerce'),
                'type' => 'text',
                'description' => __('Optional. Overrides the default sender name on the customer-facing email.', 'vorgio-for-woocommerce'),
                'default' => '',
                'desc_tip' => true,
            ],
            'due_offset_days' => [
                'title' => __('Payment terms (days)', 'vorgio-for-woocommerce'),
                'type' => 'number',
                'description' => __('Days the customer has to pay the invoice. Used as due_offset_days on the Vorgio invoice.', 'vorgio-for-woocommerce'),
                'default' => '14',
                'custom_attributes' => ['min' => 0, 'max' => 255, 'step' => 1],
                'desc_tip' => true,
            ],
            'tax_rate' => [
                'title' => __('Fallback tax rate (%)', 'vorgio-for-woocommerce'),
                'type' => 'number',
                'description' => __('Used only while WooCommerce taxes are turned off: prices are then read as including tax at this rate. An empty or out-of-range value means 19 %. With taxes on, each invoice takes the rate from its order.', 'vorgio-for-woocommerce'),
                'default' => '19',
                'custom_attributes' => ['min' => 0, 'max' => 100, 'step' => '0.01'],
                'desc_tip' => true,
            ],
            'email_subject_template' => [
                'title' => __('Email subject', 'vorgio-for-woocommerce'),
                'type' => 'text',
                'description' => __('Available placeholders: {order_number}, {site_name}.', 'vorgio-for-woocommerce'),
                'default' => __('Your invoice for order {order_number}', 'vorgio-for-woocommerce'),
                'desc_tip' => true,
            ],
            'email_body_template' => [
                'title' => __('Email body', 'vorgio-for-woocommerce'),
                'type' => 'textarea',
                'description' => __('Available placeholders: {order_number}, {site_name}, {customer_name}.', 'vorgio-for-woocommerce'),
                'default' => __("Hello {customer_name},\n\nthank you for your order {order_number}. Please find your invoice attached.\n\nKind regards,\n{site_name}", 'vorgio-for-woocommerce'),
                'desc_tip' => true,
                'css' => 'min-height: 120px;',
            ],
            'debug_logging' => [
                'title' => __('Debug logging', 'vorgio-for-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Log API requests + webhook deliveries to the WooCommerce log.', 'vorgio-for-woocommerce'),
                'default' => 'no',
            ],
        ];
    }

    /**
     * Renders a password field (API token, webhook secret) always empty, so
     * the stored secret never reaches the browser. WooCommerce's default
     * puts the stored value into the input's `value`. A stored secret is
     * announced by the placeholder instead; {@see self::validate_password_field()}
     * keeps it when the field is submitted empty.
     *
     * @param string $key
     * @param array<string, mixed> $data
     *
     * @return string
     */
    public function generate_password_html($key, $data)
    {
        if (trim((string) $this->get_option($key)) !== '') {
            $data['placeholder'] = __('Stored — leave empty to keep', 'vorgio-for-woocommerce');
        }

        $stored = $this->settings[$key] ?? null;
        $this->settings[$key] = '';

        try {
            return parent::generate_password_html($key, $data);
        } finally {
            if ($stored === null) {
                unset($this->settings[$key]);
            } else {
                $this->settings[$key] = $stored;
            }
        }
    }

    /**
     * Keeps the stored secret when its field is submitted empty: the field
     * is always rendered empty ({@see self::generate_password_html()}), so
     * an empty value means "unchanged", not "remove". A new value replaces
     * the stored one.
     *
     * @param string $key
     * @param string|null $value
     *
     * @return string
     */
    public function validate_password_field($key, $value)
    {
        $posted = (string) parent::validate_password_field($key, $value);

        return $posted !== '' ? $posted : (string) $this->get_option($key);
    }

    /**
     * Issues the Vorgio invoice and leaves the order unpaid `on-hold`.
     *
     * WooCommerce calls this for a `pending` / `failed` order from the classic
     * checkout, the Store API (block checkout) and the pay-for-order page, and
     * does not mark the order paid on `success`; only the `invoice.paid`
     * webhook does that. A retry after a failure replays the stored operation
     * id, so it never creates a second invoice.
     *
     * @return array{result: string, redirect: string}
     */
    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);
        if (! $order instanceof WC_Order || ! (new CheckoutHandler())->handle($order)) {
            wc_add_notice(
                __('We could not issue your invoice. Please try again or contact us if the problem persists.', 'vorgio-for-woocommerce'),
                'error',
            );

            return [
                'result' => 'failure',
                'redirect' => '',
            ];
        }

        return [
            'result' => 'success',
            'redirect' => $this->get_return_url($order),
        ];
    }

    /**
     * Offered only when enabled, configured and the current cart can be
     * invoiced: in EUR and at one tax rate. A cart in another currency, or
     * one that mixes rates (7 % and 19 %, or taxed goods with untaxed
     * shipping), is not offered the gateway, since {@see CheckoutHandler}
     * would refuse its order anyway.
     */
    public function is_available()
    {
        if ($this->enabled !== 'yes') {
            return false;
        }

        if (trim((string) $this->get_option('api_token')) === '') {
            return false;
        }

        if (! parent::is_available()) {
            return false;
        }

        $cart = $this->checkoutCart();

        // get_woocommerce_currency() is the currency active for this request,
        // the one a currency switcher picked, i.e. the one the order will carry.
        return $cart === null
            || (self::isSupportedCurrency((string) get_woocommerce_currency())
                && OrderTaxRate::forCart($cart, $this->settings) !== null);
    }

    /**
     * Whether Vorgio can invoice in `$currency` (an ISO 4217 code, compared
     * case-insensitively).
     */
    public static function isSupportedCurrency(string $currency): bool
    {
        return strtoupper(trim($currency)) === self::CURRENCY;
    }

    /**
     * The cart being checked out, or null where no checkout cart is in play:
     * no cart (admin, REST, cron) or the pay-for-order page, whose order is
     * not the session cart. {@see CheckoutHandler} remains the defence there.
     */
    private function checkoutCart(): ?WC_Cart
    {
        $cart = function_exists('WC') ? WC()->cart : null;
        if (! $cart instanceof WC_Cart) {
            return null;
        }

        if (function_exists('is_checkout_pay_page') && is_checkout_pay_page()) {
            return null;
        }

        return $cart;
    }
}
