<?php

declare(strict_types=1);

namespace Vorgio\WooCommerce\Tests\Stubs;

/**
 * Minimal stand-in for WooCommerce's WC_Order. Captures the methods our
 * code-under-test calls — get_meta, update_meta_data, status transitions,
 * line items — without dragging in the WC autoloader.
 */
class WC_OrderStub
{
    /** @var array<int, self> */
    private static array $registry = [];

    /** @var array<string, string> */
    private array $meta = [];

    /** `wc_get_is_paid_statuses()`. */
    private const PAID_STATUSES = ['processing', 'completed'];

    /** `woocommerce_valid_order_statuses_for_payment_complete`, unfiltered. */
    private const PAYMENT_COMPLETE_STATUSES = ['on-hold', 'pending', 'failed', 'cancelled'];

    private string $status = 'pending';

    private ?\DateTimeImmutable $datePaid = null;

    private string $transactionId = '';

    /** @var array<int, array{type: string, fn: string|null}> */
    private array $notes = [];

    /** @var array<int, array<string, string>> Meta as it stood at each save(), oldest first. */
    private array $savedMeta = [];

    /** @var array<int, string> Keys passed to update_meta_data(), oldest first. */
    private array $metaWrites = [];

    public function __construct(
        private int $id = 1,
        private string $paymentMethod = '',
        private string $email = '',
        private string $firstName = '',
        private string $lastName = '',
        private string $company = '',
        private string $address1 = '',
        private string $address2 = '',
        private string $postcode = '',
        private string $city = '',
        private string $country = 'DE',
        private int $customerId = 0,
        private string $orderKey = 'wc_order_test',
        private string $currency = 'EUR',
        private float $subtotal = 0.0,
        private float $discount = 0.0,
        /** @var array<int, WC_OrderItemStub> */
        private array $lineItems = [],
        /** @var array<int, WC_OrderItemStub> */
        private array $shippingItems = [],
        /** @var array<int, WC_OrderItemStub> */
        private array $feeItems = [],
        private bool $paid = false,
        private ?\DateTimeImmutable $dateCreated = null,
        private float $total = 0.0,
        private float $totalTax = 0.0,
        /** @var array<int, WC_TaxItemStub> */
        private array $taxItems = [],
    ) {
        self::$registry[$id] = $this;
    }

    public static function resetRegistry(): void
    {
        self::$registry = [];
    }

    public static function find(int $id): ?self
    {
        return self::$registry[$id] ?? null;
    }

    /**
     * @return array<int, self>
     */
    public static function findByMeta(string $key, string $value): array
    {
        $matches = [];
        foreach (self::$registry as $order) {
            if (($order->meta[$key] ?? null) === $value) {
                $matches[] = $order;
            }
        }

        return $matches;
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_payment_method(): string
    {
        return $this->paymentMethod;
    }

    public function set_payment_method(string $method): void
    {
        $this->paymentMethod = $method;
    }

    public function get_billing_email(): string
    {
        return $this->email;
    }

    public function get_billing_first_name(): string
    {
        return $this->firstName;
    }

    public function get_billing_last_name(): string
    {
        return $this->lastName;
    }

    public function get_billing_company(): string
    {
        return $this->company;
    }

    public function get_billing_address_1(): string
    {
        return $this->address1;
    }

    /**
     * Like WC_Order::set_billing_address_1(): the customer changed the address
     * before a retry.
     */
    public function set_billing_address_1(string $address): void
    {
        $this->address1 = $address;
    }

    public function get_billing_address_2(): string
    {
        return $this->address2;
    }

    public function get_billing_postcode(): string
    {
        return $this->postcode;
    }

    public function get_billing_city(): string
    {
        return $this->city;
    }

    public function get_billing_country(): string
    {
        return $this->country;
    }

    public function get_customer_id(): int
    {
        return $this->customerId;
    }

    public function get_order_key(): string
    {
        return $this->orderKey;
    }

    public function get_order_number(): string
    {
        return (string) $this->id;
    }

    public function get_currency(): string
    {
        return $this->currency;
    }

    public function get_subtotal(): float
    {
        return $this->subtotal;
    }

    public function get_discount_total(): float
    {
        return $this->discount;
    }

    /**
     * Like WC_Order::get_date_created(): a date in the site's timezone, or
     * null for an order that was never saved.
     */
    public function get_date_created(): ?\DateTimeImmutable
    {
        return $this->dateCreated;
    }

    public function get_total(): float
    {
        return $this->total;
    }

    /**
     * Like WC_Order::set_total(): the order was recalculated, e.g. after the
     * merchant added an item.
     */
    public function set_total(float $total): void
    {
        $this->total = $total;
    }

    public function get_total_tax(): float
    {
        return $this->totalTax;
    }

    /**
     * Drop the order's items of one type, or all of them, as WooCommerce does
     * when it resumes an order on a checkout retry (`woocommerce_resume_order`).
     */
    public function remove_order_items(?string $type = null): void
    {
        if ($type === null || $type === 'line_item') {
            $this->lineItems = [];
        }
        if ($type === null || $type === 'shipping') {
            $this->shippingItems = [];
        }
        if ($type === null || $type === 'fee') {
            $this->feeItems = [];
        }
        if ($type === null || $type === 'tax') {
            $this->taxItems = [];
        }
    }

    public function add_item(WC_OrderItemStub $item): void
    {
        match (true) {
            $item instanceof WC_ShippingItemStub => $this->shippingItems[] = $item,
            $item instanceof WC_FeeItemStub => $this->feeItems[] = $item,
            $item instanceof WC_TaxItemStub => $this->taxItems[] = $item,
            default => $this->lineItems[] = $item,
        };
    }

    /**
     * @return array<int, WC_OrderItemStub>
     */
    public function get_items(string $type = 'line_item'): array
    {
        return match ($type) {
            'line_item' => $this->lineItems,
            'shipping' => $this->shippingItems,
            'fee' => $this->feeItems,
            'tax' => $this->taxItems,
            default => [],
        };
    }

    public function get_meta(string $key, bool $single = true): string
    {
        return $this->meta[$key] ?? '';
    }

    public function update_meta_data(string $key, $value): void
    {
        $this->meta[$key] = (string) $value;
        $this->metaWrites[] = $key;
    }

    /**
     * @return array<int, string>
     */
    public function get_meta_writes(): array
    {
        return $this->metaWrites;
    }

    public function delete_meta_data(string $key): void
    {
        unset($this->meta[$key]);
    }

    /**
     * Like WC_Order::update_status(): the note is recorded with the status
     * transition, so setting the status the order already has adds no note.
     */
    public function update_status(string $status, string $note = ''): void
    {
        $changed = $status !== $this->status;
        $this->status = $status;
        if ($changed && $note !== '') {
            $this->notes[] = ['type' => 'status', 'fn' => $note];
        }
    }

    public function add_order_note(string $note): void
    {
        $this->notes[] = ['type' => 'note', 'fn' => $note];
    }

    public function get_status(): string
    {
        return $this->status;
    }

    public function save(): int
    {
        $this->savedMeta[] = $this->meta;

        return $this->id;
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function get_saved_meta(): array
    {
        return $this->savedMeta;
    }

    /**
     * Like WC_Order::is_paid(): true in the paid statuses (`processing`,
     * `completed`), whatever set them, and after payment_complete().
     */
    public function is_paid(): bool
    {
        return $this->paid || in_array($this->status, self::PAID_STATUSES, true);
    }

    /**
     * Like WC_Order::get_date_paid(): set by payment_complete(), null before.
     */
    public function get_date_paid(): ?\DateTimeImmutable
    {
        return $this->datePaid;
    }

    public function get_transaction_id(): string
    {
        return $this->transactionId;
    }

    public function set_transaction_id(string $transactionId): void
    {
        $this->transactionId = $transactionId;
    }

    /**
     * Like WC_Order::payment_complete(): acts only on an order in one of the
     * statuses WooCommerce completes a payment from, and stores the
     * transaction id only then. The status move to `processing` is left out;
     * no test relies on it.
     */
    public function payment_complete(string $transactionId = ''): bool
    {
        if (! in_array($this->status, self::PAYMENT_COMPLETE_STATUSES, true)) {
            return false;
        }

        if ($transactionId !== '') {
            $this->transactionId = $transactionId;
        }
        $this->paid = true;
        $this->datePaid = new \DateTimeImmutable();

        return true;
    }

    /**
     * @return array<int, array{type: string, fn: string|null}>
     */
    public function get_notes(): array
    {
        return $this->notes;
    }
}

/**
 * A line item. Stands in for WC_Order_Item_Product, so it carries the
 * product and variation id too (0 when the product is gone). `$taxes` is
 * what WooCommerce's `get_taxes()` returns: `['total' => [rate id =>
 * amount], 'subtotal' => [rate id => amount]]` (shipping and fees have no
 * `subtotal`), empty for an untaxed line.
 */
class WC_OrderItemStub
{
    public function __construct(
        private string $name = 'Item',
        private int $quantity = 1,
        private float $subtotal = 0.0,
        private float $total = 0.0,
        private int $id = 0,
        private int $productId = 0,
        private int $variationId = 0,
        /** @var array<string, array<int, string>> */
        private array $taxes = [],
    ) {
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function get_taxes(): array
    {
        return $this->taxes;
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_product_id(): int
    {
        return $this->productId;
    }

    public function get_variation_id(): int
    {
        return $this->variationId;
    }

    public function get_name(): string
    {
        return $this->name;
    }

    public function get_quantity(): int
    {
        return $this->quantity;
    }

    public function get_subtotal(): float
    {
        return $this->subtotal;
    }

    public function get_total(): float
    {
        return $this->total;
    }
}

class WC_ShippingItemStub extends WC_OrderItemStub
{
    public function __construct(
        string $name = 'Item',
        float $total = 0.0,
        int $id = 0,
        private string $methodId = '',
        array $taxes = [],
    ) {
        parent::__construct(name: $name, total: $total, id: $id, taxes: $taxes);
    }

    public function get_method_id(): string
    {
        return $this->methodId;
    }
}

class WC_FeeItemStub extends WC_OrderItemStub
{
}

/**
 * An order's tax line (WC_Order_Item_Tax): one per rate the order was taxed
 * with, recording that rate's percent at the time. `$ratePercent` is null for
 * orders taxed before WooCommerce 3.7, which did not store it.
 */
class WC_TaxItemStub extends WC_OrderItemStub
{
    public function __construct(
        private int $rateId = 0,
        private ?float $ratePercent = null,
    ) {
        parent::__construct(name: 'Tax');
    }

    public function get_rate_id(): int
    {
        return $this->rateId;
    }

    public function get_rate_percent(): ?float
    {
        return $this->ratePercent;
    }
}

/**
 * Stand-in for WooCommerce Blocks' AbstractPaymentMethodType, with its
 * defaults: settings read through get_setting(), always active, no scripts,
 * `products` as the one supported feature and no client data. Properties stay
 * untyped like WooCommerce's, so a subclass can redeclare `$name`.
 */
abstract class AbstractPaymentMethodTypeStub
{
    /** @var string */
    protected $name = '';

    /** @var array<string, mixed> */
    protected $settings = [];

    abstract public function initialize();

    protected function get_setting($name, $default = '')
    {
        return $this->settings[$name] ?? $default;
    }

    public function get_name()
    {
        return $this->name;
    }

    public function is_active()
    {
        return true;
    }

    public function get_payment_method_script_handles()
    {
        return [];
    }

    public function get_payment_method_script_handles_for_admin()
    {
        return $this->get_payment_method_script_handles();
    }

    public function get_supported_features()
    {
        return ['products'];
    }

    public function get_payment_method_data()
    {
        return [];
    }
}

/**
 * Stand-in for WooCommerce Blocks' PaymentMethodRegistry: keeps what is
 * registered by name and, like WooCommerce, refuses a second integration
 * under a name already taken.
 */
final class PaymentMethodRegistryStub
{
    /** @var array<string, AbstractPaymentMethodTypeStub> */
    private array $registered = [];

    public function register(AbstractPaymentMethodTypeStub $integration): bool
    {
        $name = $integration->get_name();
        if (isset($this->registered[$name])) {
            return false;
        }

        $this->registered[$name] = $integration;

        return true;
    }

    /**
     * @return array<string, AbstractPaymentMethodTypeStub>
     */
    public function get_all_registered(): array
    {
        return $this->registered;
    }
}

if (! class_exists(\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType::class, false)) {
    class_alias(AbstractPaymentMethodTypeStub::class, \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType::class);
}

if (! class_exists(\Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry::class, false)) {
    class_alias(PaymentMethodRegistryStub::class, \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry::class);
}

if (! class_exists(\WC_Order_Item_Shipping::class, false)) {
    class_alias(WC_ShippingItemStub::class, \WC_Order_Item_Shipping::class);
}

if (! class_exists(\WC_Order_Item_Fee::class, false)) {
    class_alias(WC_FeeItemStub::class, \WC_Order_Item_Fee::class);
}

if (! class_exists(\WC_Order_Item_Tax::class, false)) {
    class_alias(WC_TaxItemStub::class, \WC_Order_Item_Tax::class);
}

if (! class_exists(\WC_Order::class, false)) {
    class_alias(WC_OrderStub::class, \WC_Order::class);
}

if (! class_exists(\WC_Order_Item_Product::class, false)) {
    class_alias(WC_OrderItemStub::class, \WC_Order_Item_Product::class);
}
