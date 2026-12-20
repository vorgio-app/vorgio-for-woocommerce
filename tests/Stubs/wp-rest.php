<?php

declare(strict_types=1);

if (! class_exists('WP_REST_Server', false)) {
    class WP_REST_Server
    {
        public const CREATABLE = 'POST';
    }
}

if (! class_exists('WP_REST_Request', false)) {
    class WP_REST_Request
    {
        /** @var array<string, string> */
        private array $headers = [];

        private string $body = '';

        public function set_body(string $body): void
        {
            $this->body = $body;
        }

        public function get_body(): string
        {
            return $this->body;
        }

        public function set_header(string $name, string $value): void
        {
            $this->headers[strtolower($name)] = $value;
        }

        public function get_header(string $name): string
        {
            return $this->headers[strtolower(str_replace('_', '-', $name))]
                ?? $this->headers[strtolower($name)]
                ?? '';
        }
    }
}

if (! class_exists('WP_REST_Response', false)) {
    class WP_REST_Response
    {
        public function __construct(public mixed $data = null, public int $status = 200)
        {
        }

        public function get_status(): int
        {
            return $this->status;
        }

        public function get_data()
        {
            return $this->data;
        }
    }
}

if (! class_exists('WC_Payment_Gateway', false)) {
    class WC_Payment_Gateway
    {
        public string $id = '';
        public string $method_title = '';
        public string $method_description = '';
        public bool $has_fields = false;
        public array $supports = [];
        /** @var array<string, mixed> */
        public array $form_fields = [];
        /** @var array<string, mixed> */
        public array $settings = [];
        public string $title = '';
        public string $description = '';
        public string $enabled = 'no';

        public function init_settings(): void
        {
            $stored = get_option('woocommerce_'.$this->id.'_settings', []);
            $this->settings = is_array($stored) ? $stored : [];
            $this->enabled = (string) ($this->settings['enabled'] ?? $this->enabled);
        }

        public function get_option(string $key, $default = null)
        {
            if (isset($this->settings[$key])) {
                return $this->settings[$key];
            }

            return $this->form_fields[$key]['default'] ?? $default;
        }

        /**
         * Mirrors `WC_Settings_API::get_field_key()`.
         */
        public function get_field_key($key): string
        {
            return 'woocommerce_'.$this->id.'_'.$key;
        }

        /**
         * Mirrors `WC_Settings_API::generate_text_html()` as far as the
         * input goes: its value is the stored option, escaped.
         *
         * @param array<string, mixed> $data
         */
        public function generate_text_html($key, $data)
        {
            $fieldKey = $this->get_field_key($key);

            return '<input type="'.esc_attr((string) ($data['type'] ?? 'text')).'"'
                .' name="'.esc_attr($fieldKey).'" id="'.esc_attr($fieldKey).'"'
                .' value="'.esc_attr((string) $this->get_option($key)).'"'
                .' placeholder="'.esc_attr((string) ($data['placeholder'] ?? '')).'" />';
        }

        /**
         * Mirrors `WC_Settings_API::generate_password_html()`.
         *
         * @param array<string, mixed> $data
         */
        public function generate_password_html($key, $data)
        {
            $data['type'] = 'password';

            return $this->generate_text_html($key, $data);
        }

        /**
         * Mirrors `WC_Settings_API::validate_text_field()`, minus `wp_kses_post()`.
         */
        public function validate_text_field($key, $value)
        {
            return trim(stripslashes((string) ($value ?? '')));
        }

        /**
         * Mirrors `WC_Settings_API::validate_password_field()`.
         */
        public function validate_password_field($key, $value)
        {
            return trim(stripslashes((string) ($value ?? '')));
        }

        /**
         * Mirrors `WC_Settings_API::process_admin_options()`: reloads the
         * stored settings, runs every field's posted value through
         * `validate_<key>_field()`, `validate_<type>_field()` or the text
         * validator, and stores the result.
         */
        public function process_admin_options()
        {
            $this->init_settings();
            $post = $GLOBALS['vorgio_wc_test_post'] ?? [];

            foreach ($this->form_fields as $key => $field) {
                $value = $post[$this->get_field_key($key)] ?? null;
                $type = (string) ($field['type'] ?? 'text');

                if (is_callable([$this, 'validate_'.$key.'_field'])) {
                    $this->settings[$key] = $this->{'validate_'.$key.'_field'}($key, $value);
                } elseif (is_callable([$this, 'validate_'.$type.'_field'])) {
                    $this->settings[$key] = $this->{'validate_'.$type.'_field'}($key, $value);
                } else {
                    $this->settings[$key] = $this->validate_text_field($key, $value);
                }
            }

            return update_option('woocommerce_'.$this->id.'_settings', $this->settings);
        }

        public function is_available()
        {
            return $this->enabled === 'yes';
        }

        public function get_return_url($order = null): string
        {
            return 'https://example.test/checkout/order-received/';
        }
    }
}

if (! class_exists('WP_Error', false)) {
    class WP_Error
    {
        public function __construct(
            public string $code = '',
            public string $message = '',
            public array $data = [],
        ) {
        }

        public function get_error_code(): string
        {
            return $this->code;
        }

        public function get_error_message(): string
        {
            return $this->message;
        }

        public function get_error_data(): array
        {
            return $this->data;
        }
    }
}

if (! class_exists('WC_Cart', false)) {
    /**
     * The parts of WooCommerce's WC_Cart the gateway reads, holding what the
     * cart last computed: items with `line_subtotal` and `line_tax_data`,
     * the shipping total and taxes over all packages, and fees as objects
     * with `total` and `tax_data`.
     */
    class WC_Cart
    {
        /**
         * @param  array<string, array<string, mixed>>  $items
         * @param  array<int, float>  $shippingTaxes  Taxes by rate id.
         * @param  list<object>  $fees
         */
        public function __construct(
            private array $items = [],
            private float $shippingTotal = 0.0,
            private array $shippingTaxes = [],
            private array $fees = [],
        ) {
        }

        public function get_cart(): array
        {
            return $this->items;
        }

        public function get_shipping_total(): float
        {
            return $this->shippingTotal;
        }

        public function get_shipping_taxes(): array
        {
            return $this->shippingTaxes;
        }

        public function get_fees(): array
        {
            return $this->fees;
        }
    }
}

if (! class_exists('WC_Tax', false)) {
    /**
     * The live tax table: the percent of each rate id in
     * `$GLOBALS['vorgio_wc_test_tax_rates']`, 0 for an unknown id like
     * WooCommerce's own lookup.
     */
    class WC_Tax
    {
        public static function get_rate_percent_value($key_or_rate): float
        {
            return (float) ($GLOBALS['vorgio_wc_test_tax_rates'][(int) $key_or_rate] ?? 0);
        }
    }
}

if (! function_exists('WC')) {
    /**
     * WooCommerce's main instance, carrying `$GLOBALS['vorgio_wc_test_cart']`
     * as its cart (null like in admin, REST and cron requests unless a test
     * sets one).
     */
    function WC(): object
    {
        return (object) ['cart' => $GLOBALS['vorgio_wc_test_cart'] ?? null];
    }
}

if (! function_exists('get_woocommerce_currency')) {
    /**
     * The currency active for the request; `EUR` unless a test sets
     * `$GLOBALS['vorgio_wc_test_currency']`.
     */
    function get_woocommerce_currency(): string
    {
        return $GLOBALS['vorgio_wc_test_currency'] ?? 'EUR';
    }
}

if (! function_exists('is_checkout_pay_page')) {
    /**
     * The pay-for-order page; on while `$GLOBALS['vorgio_wc_test_pay_page']`
     * is true.
     */
    function is_checkout_pay_page(bool $use_query_params = false): bool
    {
        return $GLOBALS['vorgio_wc_test_pay_page'] ?? false;
    }
}
