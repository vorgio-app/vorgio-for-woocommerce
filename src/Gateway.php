<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce;

use Vorgio\WooCommerce\Support\SdkFactory;
use WC_Order;
use WC_Payment_Gateway;

/**
 * "Pay by invoice (Vorgio)" — a WC_Payment_Gateway that defers actual
 * invoice issuance to the {@see Checkout\CheckoutHandler} hook on
 * `woocommerce_checkout_order_processed`.
 *
 * The gateway itself just collects merchant configuration (token, webhook
 * secret, fulfilment trigger, default language, optional sender override)
 * and returns a `success` result that points the customer at the
 * `order-received` page.
 */
class Gateway extends WC_Payment_Gateway
{
    public const ID = 'vorgio';

    public const TRIGGER_INVOICE_SENT = 'invoice.sent';
    public const TRIGGER_INVOICE_PAID = 'invoice.paid';

    public function __construct()
    {
        $this->id = self::ID;
        $this->method_title = __('Pay by invoice (Vorgio)', 'vorgio-for-woocommerce');
        $this->method_description = __('Issue a Vorgio invoice on checkout and email it to the customer. The order is held until Vorgio confirms the invoice was sent (and optionally paid).', 'vorgio-for-woocommerce');
        $this->has_fields = false;
        $this->supports = ['products'];

        $this->init_form_fields();
        $this->init_settings();

        $this->title = (string) $this->get_option('title');
        $this->description = (string) $this->get_option('description');

        add_action('woocommerce_update_options_payment_gateways_'.$this->id, [$this, 'process_admin_options']);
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
                'default' => __('Pay by invoice', 'vorgio-for-woocommerce'),
                'desc_tip' => true,
            ],
            'description' => [
                'title' => __('Description', 'vorgio-for-woocommerce'),
                'type' => 'textarea',
                'description' => __('Shown to the customer at checkout, under the title.', 'vorgio-for-woocommerce'),
                'default' => __('You will receive an invoice by email after placing the order. Pay by bank transfer within the period stated on the invoice.', 'vorgio-for-woocommerce'),
                'desc_tip' => true,
            ],
            'api_token' => [
                'title' => __('Vorgio API token', 'vorgio-for-woocommerce'),
                'type' => 'password',
                'description' => __('Create a token in Vorgio with the Payment-provider integration preset (act_…).', 'vorgio-for-woocommerce'),
                'default' => '',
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
                'title' => __('Tax rate (%)', 'vorgio-for-woocommerce'),
                'type' => 'number',
                'description' => __('Tax percentage applied to the invoice. Vorgio computes totals from this rate.', 'vorgio-for-woocommerce'),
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
     * Customer-facing process. The actual API call happens later in
     * {@see Checkout\CheckoutHandler} on `woocommerce_checkout_order_processed`,
     * because that hook fires inside the checkout transaction with the order
     * already persisted, which is what we need to attach the Vorgio invoice
     * ID to as order meta.
     *
     * @return array{result: string, redirect: string}
     */
    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);
        if (! $order instanceof WC_Order) {
            return [
                'result' => 'failure',
                'redirect' => '',
            ];
        }

        $error = $order->get_meta('_vorgio_checkout_error', true);
        if (is_string($error) && $error !== '') {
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

    public function is_available()
    {
        if ($this->enabled !== 'yes') {
            return false;
        }

        if (trim((string) $this->get_option('api_token')) === '') {
            return false;
        }

        return parent::is_available();
    }
}
