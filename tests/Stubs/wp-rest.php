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

        public function process_admin_options(): bool
        {
            return true;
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
