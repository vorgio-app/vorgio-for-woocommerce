<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Checkout;

use WC_Order;

/**
 * Builds the body for `POST /v1/checkouts` from a WC_Order plus the
 * gateway settings. Pure — no side effects, no SDK calls — so the
 * handler can hand it straight to `$vorgio->checkouts()->create(...)`.
 *
 * The shape mirrors {@see App\Http\Requests\Api\V1\StoreCheckoutRequest}.
 */
final class PayloadBuilder
{
    /**
     * @param  array<string, mixed>  $settings  Gateway settings array.
     * @param  string  $operationId  The order's UUIDv7 operation id; the position ids derive from it and `metadata.wc_operation_id` carries it.
     * @return array<string, mixed>
     *
     * @throws \DomainException for an order whose taxes an invoice cannot show ({@see self::resolveTaxRate()})
     */
    public static function build(WC_Order $order, array $settings, string $operationId): array
    {
        $billingEmail = (string) $order->get_billing_email();
        $billingFirstName = (string) $order->get_billing_first_name();
        $billingLastName = (string) $order->get_billing_last_name();
        $billingCompany = (string) $order->get_billing_company();

        $name = $billingCompany !== ''
            ? $billingCompany
            : trim($billingFirstName.' '.$billingLastName);
        $nameAddition = $billingCompany !== '' && trim($billingFirstName.' '.$billingLastName) !== ''
            ? trim($billingFirstName.' '.$billingLastName)
            : null;

        $address = trim((string) $order->get_billing_address_1());
        $addressAddition = trim((string) $order->get_billing_address_2()) ?: null;

        $language = self::resolveLanguage($order, $settings);
        $rate = self::resolveRate($order);
        $taxRate = self::resolveTaxRate($order, $settings);

        $client = [
            'external_id' => self::resolveExternalId($order),
            'name' => $name !== '' ? $name : __('Customer', 'vorgio-for-woocommerce'),
            'name_addition' => $nameAddition,
            'address' => $address !== '' ? $address : '-',
            'address_addition' => $addressAddition,
            'zip' => (string) $order->get_billing_postcode(),
            'city' => (string) $order->get_billing_city(),
            'country' => strtoupper((string) $order->get_billing_country()) ?: 'DE',
            'email' => $billingEmail !== '' ? $billingEmail : null,
            'language' => $language,
            'rate' => $rate,
            'vat' => $taxRate,
            'default_position_mode' => 'fixed',
        ];

        $client = array_filter($client, static fn ($value) => $value !== null);

        $invoice = [
            'tax_rate' => $taxRate,
            'due_offset_days' => (int) ($settings['due_offset_days'] ?? 14),
            /* translators: %s: order number */
            'subject' => sprintf(__('Order %s', 'vorgio-for-woocommerce'), (string) $order->get_order_number()),
            // With WooCommerce taxes off the order's prices are gross at the fallback rate.
            'positions' => wc_tax_enabled()
                ? LineItemMapper::map($order, $operationId, invoiceRate: $taxRate)
                : LineItemMapper::map($order, $operationId, grossRate: $taxRate),
        ];

        $send = [
            'subject' => self::renderTemplate(
                (string) ($settings['email_subject_template'] ?? __('Your invoice for order {order_number}', 'vorgio-for-woocommerce')),
                $order,
            ),
            'body' => self::renderTemplate(
                (string) ($settings['email_body_template'] ?? ''),
                $order,
            ),
        ];

        $metadata = [
            'wc_order_id' => (int) $order->get_id(),
            'wc_order_number' => (string) $order->get_order_number(),
            'wc_currency' => (string) $order->get_currency(),
            // Unique per attempt across shops and database restores, unlike
            // the order id: {@see OrphanReconciler} cancels only invoices
            // that carry the attempt's own operation id.
            'wc_operation_id' => $operationId,
            'source' => 'vorgio-for-woocommerce',
            'source_version' => defined('VORGIO_WC_VERSION') ? VORGIO_WC_VERSION : 'dev',
        ];

        return [
            'client' => $client,
            'invoice' => $invoice,
            'send' => $send,
            'metadata' => $metadata,
        ];
    }

    private static function resolveExternalId(WC_Order $order): string
    {
        $customerId = (int) $order->get_customer_id();
        if ($customerId > 0) {
            return 'wc_customer_'.$customerId;
        }

        // Guest checkout: scope by order so future orders from the same email
        // address still find-or-create cleanly on email match server-side.
        return 'wc_order_'.(int) $order->get_id();
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function resolveLanguage(WC_Order $order, array $settings): string
    {
        $default = (string) ($settings['default_language'] ?? 'de');

        $locale = (string) $order->get_meta('wp_user_locale', true);

        if ($locale === '') {
            $locale = (string) ($order->get_meta('_locale', true) ?? '');
        }

        if (str_starts_with($locale, 'de')) {
            return 'de';
        }
        if (str_starts_with($locale, 'en')) {
            return 'en';
        }

        return in_array($default, ['de', 'en'], true) ? $default : 'de';
    }

    /**
     * The invoice's tax rate in percent, which every position without its
     * own is taxed at and which the client gets as default: the order's own
     * ({@see OrderTaxRate::forOrder()}) when WooCommerce taxes are on, the
     * gateway setting ({@see OrderTaxRate::fallback()}) otherwise.
     *
     * @param  array<string, mixed>  $settings
     *
     * @throws \DomainException for an order {@see OrderTaxRate::forOrder()}
     *                           finds no rate for, which the caller must refuse
     *                           before building its payload
     */
    private static function resolveTaxRate(WC_Order $order, array $settings): float
    {
        $taxRate = OrderTaxRate::forOrder($order, $settings);
        if ($taxRate === null) {
            throw new \DomainException(sprintf('Order %d has taxes an invoice cannot show.', (int) $order->get_id()));
        }

        return $taxRate;
    }

    /**
     * Vorgio's `client.rate` is the default hourly rate in cents. WC orders
     * don't carry an hourly rate so we default to 0 — invoices created via
     * checkouts always use mode=fixed positions, where `rate` is irrelevant.
     */
    private static function resolveRate(WC_Order $order): int
    {
        unset($order);

        return 0;
    }

    private static function renderTemplate(string $template, WC_Order $order): string
    {
        $customerName = trim($order->get_billing_first_name().' '.$order->get_billing_last_name());
        if ($customerName === '') {
            $customerName = (string) $order->get_billing_company();
        }
        if ($customerName === '') {
            $customerName = __('Customer', 'vorgio-for-woocommerce');
        }

        $replacements = [
            '{order_number}' => (string) $order->get_order_number(),
            '{site_name}' => function_exists('get_bloginfo') ? (string) get_bloginfo('name') : '',
            '{customer_name}' => $customerName,
        ];

        return strtr($template, $replacements);
    }
}
