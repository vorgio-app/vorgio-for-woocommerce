import { wp, wpEvalJson } from './wp';

/** What a spec asserts about an order, read through WooCommerce's CRUD API. */
export interface OrderState {
    id: number;
    status: string;
    totalCents: number;
    paymentMethod: string;
    transactionId: string;
    invoiceId: string;
    invoiceNumber: string;
    mailEventId: string;
    operationId: string;
    checkoutError: string;
    /** Order note texts, oldest first. */
    notes: string[];
}

export const CUSTOMER = { username: 'customer', password: 'password' } as const;
export const ADMIN = { username: 'admin', password: 'password' } as const;

/** A fictitious guest; nothing of it is a real person. */
export const GUEST = {
    email: 'guest@example.test',
    firstName: 'Max',
    lastName: 'Muster',
    address: 'Teststraße 3',
    postcode: '10115',
    city: 'Berlin',
} as const;

/** The non-secret gateway defaults every spec starts from. */
export const GATEWAY_DEFAULTS = {
    enabled: 'yes',
    fulfilment_trigger: 'invoice.sent',
    order_status_after_trigger: 'processing',
} as const;

export function orderState(orderId: number): OrderState {
    return wpEvalJson<OrderState>(`
        $o = wc_get_order((int) $input);
        $notes = array_reverse(wc_get_order_notes(['order_id' => $o->get_id(), 'order' => 'DESC']));
        echo wp_json_encode([
            'id' => $o->get_id(),
            'status' => $o->get_status(),
            'totalCents' => (int) round((float) $o->get_total() * 100),
            'paymentMethod' => $o->get_payment_method(),
            'transactionId' => (string) $o->get_transaction_id(),
            'invoiceId' => (string) $o->get_meta('_vorgio_invoice_id'),
            'invoiceNumber' => (string) $o->get_meta('_vorgio_invoice_number'),
            'mailEventId' => (string) $o->get_meta('_vorgio_mail_event_id'),
            'operationId' => (string) $o->get_meta('_vorgio_operation_id'),
            'checkoutError' => (string) $o->get_meta('_vorgio_checkout_error'),
            'notes' => array_map(static fn ($n) => wp_strip_all_tags($n->content), $notes),
        ]);
    `, orderId);
}

/** The newest order's id, or 0 when the shop has none. */
export function latestOrderId(): number {
    return wpEvalJson<number>(`
        $ids = wc_get_orders(['limit' => 1, 'orderby' => 'id', 'order' => 'DESC', 'return' => 'ids']);
        echo (int) ($ids[0] ?? 0);
    `);
}

export function productIds(...skus: string[]): number[] {
    return wpEvalJson<number[]>('echo wp_json_encode(array_map("wc_get_product_id_by_sku", $input));', skus);
}

/** A percentage coupon and a flat rate for Germany, created for one spec. */
export interface CouponAndShipping {
    couponCode: string;
    couponId: number;
    zoneId: number;
}

/** Creates a coupon over `percent` % and a taxable flat rate of `cost`; undo with {@see removeCouponAndShipping()}. */
export function createCouponAndShipping(percent: number, cost: string): CouponAndShipping {
    return wpEvalJson<CouponAndShipping>(`
        $coupon = new WC_Coupon();
        $coupon->set_code('e2e-' . strtolower(wp_generate_password(8, false)));
        $coupon->set_discount_type('percent');
        $coupon->set_amount((string) $input['percent']);
        $coupon->save();
        $zone = new WC_Shipping_Zone();
        $zone->set_zone_name('E2E Germany');
        $zone->add_location('DE', 'country');
        $zone->save();
        $method = $zone->add_shipping_method('flat_rate');
        update_option("woocommerce_flat_rate_{$method}_settings", ['title' => 'Flat rate', 'tax_status' => 'taxable', 'cost' => $input['cost']]);
        WC_Cache_Helper::get_transient_version('shipping', true);
        echo wp_json_encode(['couponCode' => $coupon->get_code(), 'couponId' => $coupon->get_id(), 'zoneId' => $zone->get_id()]);
    `, { percent, cost });
}

export function removeCouponAndShipping(fixture: CouponAndShipping): void {
    wpEvalJson<boolean>(`
        (new WC_Coupon((int) $input['couponId']))->delete(true);
        WC_Shipping_Zones::delete_zone((int) $input['zoneId']);
        WC_Cache_Helper::get_transient_version('shipping', true);
        echo 'true';
    `, fixture);
}

/** Merges `patch` into the gateway settings. Never pass a real token or secret: values travel in argv. */
export function patchGatewaySettings(patch: Record<string, string>): void {
    wpEvalJson<boolean>(`
        $s = get_option('woocommerce_vorgio_settings', []);
        update_option('woocommerce_vorgio_settings', array_merge(is_array($s) ? $s : [], $input));
        echo 'true';
    `, patch);
}

/** Empties the customer's cart kept between logins (session row and persistent cart). */
export function emptyCustomerCart(username: string): void {
    wpEvalJson<boolean>(`
        $user = get_user_by('login', $input);
        if ($user) {
            (new WC_Session_Handler())->delete_session($user->ID);
            delete_user_meta($user->ID, '_woocommerce_persistent_cart_' . get_current_blog_id());
        }
        echo 'true';
    `, username);
}

/** Runs the gateway's process_payment() for an existing order again, as a re-fired hook would. */
export function reprocessPayment(orderId: number): string {
    return wpEvalJson<string>(`
        $gateway = WC()->payment_gateways()->payment_gateways()['vorgio'];
        $result = $gateway->process_payment((int) $input);
        echo wp_json_encode((string) ($result['result'] ?? ''));
    `, orderId);
}

export function locale(): string {
    return wp('eval', 'echo get_locale();');
}

export function hposEnabled(): boolean {
    return wp('option', 'get', 'woocommerce_custom_orders_table_enabled') === 'yes';
}
