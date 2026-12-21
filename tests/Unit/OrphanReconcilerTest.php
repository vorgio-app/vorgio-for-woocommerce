<?php

declare(strict_types=1);

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Vorgio\Support\OperationDerivation;
use Vorgio\WooCommerce\Checkout\CheckoutHandler;
use Vorgio\WooCommerce\Checkout\OrphanReconciler;
use Vorgio\WooCommerce\Tests\Stubs\WC_OrderStub;

const VORGIO_TEST_ORPHAN_ID = '0193f7b0-2c4d-7e1f-8a9b-1c2d3e4f5a6b';
const VORGIO_TEST_ORPHAN_OPERATION_ID = '0193f7b0-aaaa-7bbb-8ccc-dddddddddddd';

/** The operation id of another attempt, e.g. another shop's order with the same id. */
const VORGIO_TEST_OTHER_OPERATION_ID = '0193f7b0-eeee-7fff-8000-111111111111';

/**
 * An order as {@see CheckoutHandler} leaves it after an attempt whose answer
 * was lost: `failed`, operation id and payload kept, no invoice id.
 */
function vorgio_test_orphan_order(int $id): WC_OrderStub
{
    $order = vorgio_test_checkout_order($id);
    $order->update_meta_data(CheckoutHandler::META_OPERATION_ID, VORGIO_TEST_ORPHAN_OPERATION_ID);
    $order->update_meta_data(CheckoutHandler::META_CHECKOUT_PAYLOAD, json_encode([
        'operation_id' => VORGIO_TEST_ORPHAN_OPERATION_ID,
        // As PayloadBuilder builds it since 1.0.2: tagged with the attempt's operation id.
        'payload' => ['client' => ['name' => 'Jane Doe'], 'metadata' => ['wc_order_id' => $id, 'wc_operation_id' => VORGIO_TEST_ORPHAN_OPERATION_ID]],
    ], JSON_THROW_ON_ERROR));
    $order->update_status('failed');

    return $order;
}

/**
 * An invoice in the API's shape, as `GET /v1/invoices` lists it.
 *
 * @param  array<string, mixed>  $extra  Members to override, e.g. `metadata`
 * @return array<string, mixed>
 */
function vorgio_test_listed_invoice(int $orderId, array $extra = []): array
{
    return array_merge([
        'id' => VORGIO_TEST_ORPHAN_ID,
        'type' => 'invoice',
        'number' => '2026-0042',
        'is_draft' => false,
        'cancels_invoice_id' => null,
        'amount_total' => 1000,
        'metadata' => [
            'wc_order_id' => $orderId,
            'wc_order_number' => (string) $orderId,
            'wc_operation_id' => VORGIO_TEST_ORPHAN_OPERATION_ID,
            'source' => 'vorgio-for-woocommerce',
        ],
    ], $extra);
}

/**
 * @param  array<int, array<string, mixed>>  $invoices
 */
function vorgio_test_invoice_list(array $invoices): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], json_encode([
        'data' => $invoices,
        'meta' => ['next_cursor' => null],
    ], JSON_THROW_ON_ERROR));
}

function vorgio_test_storno_created(): Response
{
    return new Response(201, ['Content-Type' => 'application/json'], json_encode([
        'data' => [
            'id' => '0193f7b0-9999-7e1f-8a9b-1c2d3e4f5a6b',
            'number' => '2026-0043',
            'cancels_invoice_id' => VORGIO_TEST_ORPHAN_ID,
            'metadata' => ['cancellation_reason' => 'x'],
        ],
    ], JSON_THROW_ON_ERROR));
}

/**
 * @return array<int, ConnectException>
 */
function vorgio_test_timed_out(string $method, string $uri): array
{
    return array_map(
        static fn (): ConnectException => new ConnectException('cURL error 28: Operation timed out', new Request($method, $uri)),
        range(1, 4),
    );
}

const VORGIO_TEST_CANCELLED_NOTE = 'Vorgio invoice 2026-0042 was cancelled: a checkout attempt of this order created it, but its answer was lost and the order failed.';

const VORGIO_TEST_PAID_NOTE = 'The customer has paid Vorgio invoice 2026-0042, although this order failed: a checkout attempt of this order '
    .'created the invoice, but its answer was lost. The invoice was not cancelled. Please check it in Vorgio and complete or refund this order by hand.';

/**
 * @return array<int, string>
 */
function vorgio_test_log_messages(): array
{
    return array_column($GLOBALS['vorgio_wc_test_logs'], 'message');
}

it('registers the action hook', function () {
    (new OrphanReconciler())->register();

    expect($GLOBALS['vorgio_wc_test_actions'][OrphanReconciler::HOOK] ?? [])->toHaveCount(1);
});

it('cancels the invoice of the lost attempt and clears the payload and the operation id', function () {
    $history = vorgio_test_mock_sdk([
        vorgio_test_invoice_list([vorgio_test_listed_invoice(700)]),
        vorgio_test_storno_created(),
    ]);
    $order = vorgio_test_orphan_order(700);

    (new OrphanReconciler())->run(700);

    $list = $history[0]['request'];
    $cancel = $history[1]['request'];
    parse_str($list->getUri()->getQuery(), $query);

    expect($history)->toHaveCount(2)
        ->and($list->getMethod())->toBe('GET')
        ->and($list->getUri()->getPath())->toBe('/api/v1/invoices')
        ->and($query)->toBe(['metadata' => ['wc_order_id' => '700', 'wc_operation_id' => VORGIO_TEST_ORPHAN_OPERATION_ID], 'include' => 'drafts', 'limit' => '100'])
        ->and($cancel->getMethod())->toBe('POST')
        ->and((string) $cancel->getUri())->toBe('https://vorgio.app/api/v1/invoices/'.VORGIO_TEST_ORPHAN_ID.'/cancel')
        ->and(json_decode((string) $cancel->getBody(), true))
        ->toBe(['reason' => 'WooCommerce order 700 failed; invoice created by a checkout attempt whose answer was lost'])
        ->and($cancel->getHeaderLine('Idempotency-Key'))
        ->toBe((new OperationDerivation(VORGIO_TEST_ORPHAN_OPERATION_ID))->idempotencyKey('invoice.cancel:'.VORGIO_TEST_ORPHAN_ID))
        ->and($order->get_status())->toBe('failed')
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->toBe('')
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe('')
        ->and($order->get_meta(OrphanReconciler::META_CANCELLED_INVOICE_IDS))->toBe(VORGIO_TEST_ORPHAN_ID)
        ->and(vorgio_test_note_texts($order))->toContain(VORGIO_TEST_CANCELLED_NOTE)
        ->and($order->get_saved_meta()[array_key_last($order->get_saved_meta())])
        ->not->toHaveKey(CheckoutHandler::META_OPERATION_ID)
        ->not->toHaveKey(CheckoutHandler::META_CHECKOUT_PAYLOAD);
});

it('does nothing on a second run', function () {
    $history = vorgio_test_mock_sdk([
        vorgio_test_invoice_list([vorgio_test_listed_invoice(701)]),
        vorgio_test_storno_created(),
    ]);
    $order = vorgio_test_orphan_order(701);
    $reconciler = new OrphanReconciler();

    $reconciler->run(701);
    $notes = vorgio_test_note_texts($order);
    $reconciler->run(701);

    expect($history)->toHaveCount(2)
        ->and(vorgio_test_note_texts($order))->toBe($notes);
});

it('leaves an order alone that recovered or holds an invoice', function (string $status, string $invoiceId) {
    $history = vorgio_test_mock_sdk([vorgio_test_invoice_list([vorgio_test_listed_invoice(702)])]);
    $order = vorgio_test_orphan_order(702);
    $order->update_status($status);
    $order->update_meta_data(CheckoutHandler::META_INVOICE_ID, $invoiceId);
    $payload = $order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD);

    (new OrphanReconciler())->run(702);

    expect($history)->toHaveCount(0)
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe(VORGIO_TEST_ORPHAN_OPERATION_ID)
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->toBe($payload);
})->with([
    'on-hold after a retry' => ['on-hold', VORGIO_TEST_ORPHAN_ID],
    'pending, retried right now' => ['pending', ''],
    'failed but holding an invoice id' => ['failed', VORGIO_TEST_ORPHAN_ID],
]);

it('does not cancel when the order recovers while the invoices are looked up', function () {
    $order = vorgio_test_orphan_order(703);
    $history = vorgio_test_mock_sdk([
        static function (RequestInterface $request) use ($order): Response {
            // A checkout retry takes the invoice over meanwhile.
            $order->update_meta_data(CheckoutHandler::META_INVOICE_ID, VORGIO_TEST_ORPHAN_ID);
            $order->delete_meta_data(CheckoutHandler::META_CHECKOUT_PAYLOAD);
            $order->update_status('on-hold');

            return vorgio_test_invoice_list([vorgio_test_listed_invoice(703)]);
        },
        vorgio_test_storno_created(),
    ]);

    (new OrphanReconciler())->run(703);

    expect($history)->toHaveCount(1)
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe(VORGIO_TEST_ORPHAN_OPERATION_ID);
});

it('cancels no invoice another order or integration owns', function (array $invoice) {
    $history = vorgio_test_mock_sdk([vorgio_test_invoice_list([$invoice])]);
    $order = vorgio_test_orphan_order(704);

    (new OrphanReconciler())->run(704);

    expect($history)->toHaveCount(1)
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->toBe('');
})->with([
    'another source' => fn () => vorgio_test_listed_invoice(704, ['metadata' => ['wc_order_id' => 704, 'wc_operation_id' => VORGIO_TEST_ORPHAN_OPERATION_ID, 'source' => 'other-shop-plugin']]),
    'no source' => fn () => vorgio_test_listed_invoice(704, ['metadata' => ['wc_order_id' => 704, 'wc_operation_id' => VORGIO_TEST_ORPHAN_OPERATION_ID]]),
    'another order id' => fn () => vorgio_test_listed_invoice(704, ['metadata' => ['wc_order_id' => 7040, 'wc_operation_id' => VORGIO_TEST_ORPHAN_OPERATION_ID, 'source' => 'vorgio-for-woocommerce']]),
    'another attempt or shop with the same order id' => fn () => vorgio_test_listed_invoice(704, ['metadata' => ['wc_order_id' => 704, 'wc_operation_id' => VORGIO_TEST_OTHER_OPERATION_ID, 'source' => 'vorgio-for-woocommerce']]),
    'no operation id, created before 1.0.2' => fn () => vorgio_test_listed_invoice(704, ['metadata' => ['wc_order_id' => 704, 'source' => 'vorgio-for-woocommerce']]),
    'a draft' => fn () => vorgio_test_listed_invoice(704, ['is_draft' => true]),
    'a Stornorechnung' => fn () => vorgio_test_listed_invoice(704, ['cancels_invoice_id' => '0193f7b0-0000-7000-8000-000000000009']),
]);

it('cancels only the invoice of its own attempt when two invoices share the order id', function () {
    $foreign = '0193f7b0-2c4d-7e1f-8a9b-000000000015';
    $history = vorgio_test_mock_sdk([
        vorgio_test_invoice_list([
            // From another shop (or a restored database) whose order had the same id.
            vorgio_test_listed_invoice(711, [
                'id' => $foreign,
                'number' => 'TEST-2026-12-15',
                'metadata' => ['wc_order_id' => 711, 'wc_operation_id' => VORGIO_TEST_OTHER_OPERATION_ID, 'source' => 'vorgio-for-woocommerce'],
            ]),
            vorgio_test_listed_invoice(711),
        ]),
        vorgio_test_storno_created(),
    ]);
    $order = vorgio_test_orphan_order(711);

    (new OrphanReconciler())->run(711);

    expect($history)->toHaveCount(2)
        ->and($history[1]['request']->getUri()->getPath())->toBe('/api/v1/invoices/'.VORGIO_TEST_ORPHAN_ID.'/cancel')
        ->and($order->get_meta(OrphanReconciler::META_CANCELLED_INVOICE_IDS))->toBe(VORGIO_TEST_ORPHAN_ID)
        ->and(vorgio_test_note_texts($order))->toContain(VORGIO_TEST_CANCELLED_NOTE)
        ->and(implode("\n", vorgio_test_note_texts($order)))->not->toContain('TEST-2026-12-15');
});

it('clears the payload but keeps the operation id when no invoice was created', function () {
    $history = vorgio_test_mock_sdk([vorgio_test_invoice_list([])]);
    $order = vorgio_test_orphan_order(705);

    (new OrphanReconciler())->run(705);

    expect($history)->toHaveCount(1)
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->toBe('')
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe(VORGIO_TEST_ORPHAN_OPERATION_ID)
        ->and($order->get_notes())->toBe([]);
});

it('asks the merchant to cancel by hand when the token may not cancel', function () {
    vorgio_test_mock_sdk([
        vorgio_test_invoice_list([vorgio_test_listed_invoice(706)]),
        vorgio_test_problem(403, 'Forbidden', 'This action is unauthorized.'),
    ]);
    $order = vorgio_test_orphan_order(706);

    (new OrphanReconciler())->run(706);

    expect(vorgio_test_note_texts($order))->toContain(
        'Vorgio invoice 2026-0042 belongs to a checkout attempt of this order whose answer was lost, and the order failed. '
        .'The API token may not cancel invoices: please cancel the invoice in Vorgio by hand.',
    )
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe(VORGIO_TEST_ORPHAN_OPERATION_ID)
        ->and($order->get_meta(OrphanReconciler::META_CANCELLED_INVOICE_IDS))->toBe('')
        ->and($GLOBALS['vorgio_wc_test_scheduled'])->toBe([]);
});

it('retries once an hour later after another error, then asks the merchant', function (array $answers) {
    $history = vorgio_test_mock_sdk([...$answers, ...$answers]);
    $order = vorgio_test_orphan_order(707);
    $reconciler = new OrphanReconciler();
    $before = time();

    $reconciler->run(707);
    $scheduled = $GLOBALS['vorgio_wc_test_scheduled'];
    $notesAfterFirst = vorgio_test_note_texts($order);

    $reconciler->run(...$scheduled[0]['args']);

    expect($scheduled)->toHaveCount(1)
        ->and($scheduled[0]['hook'])->toBe(OrphanReconciler::HOOK)
        ->and($scheduled[0]['args'])->toBe([707, 2])
        ->and($scheduled[0]['group'])->toBe(OrphanReconciler::GROUP)
        ->and($scheduled[0]['timestamp'])->toBeGreaterThanOrEqual($before + 3600)->toBeLessThanOrEqual(time() + 3600)
        ->and($notesAfterFirst)->toBe([])
        ->and($GLOBALS['vorgio_wc_test_scheduled'])->toHaveCount(1)
        ->and(vorgio_test_note_texts($order))->toHaveCount(1)
        ->and(vorgio_test_note_texts($order)[0])->toContain('by hand')
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe(VORGIO_TEST_ORPHAN_OPERATION_ID)
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->not->toBe('')
        ->and(count($history))->toBe(2 * count($answers));
})->with([
    'the lookup times out' => fn () => vorgio_test_timed_out('GET', 'https://vorgio.app/api/v1/invoices'),
    'the cancel is refused with a 422' => fn () => [
        vorgio_test_invoice_list([vorgio_test_listed_invoice(707)]),
        vorgio_test_problem(422, 'Unprocessable Entity', 'The invoice is already cancelled.'),
    ],
    'the cancel times out' => fn () => [
        vorgio_test_invoice_list([vorgio_test_listed_invoice(707)]),
        ...vorgio_test_timed_out('POST', 'https://vorgio.app/api/v1/invoices/'.VORGIO_TEST_ORPHAN_ID.'/cancel'),
    ],
]);

it('replays the cancel under the same key after a lost answer', function () {
    $history = vorgio_test_mock_sdk([
        vorgio_test_invoice_list([vorgio_test_listed_invoice(708)]),
        ...vorgio_test_timed_out('POST', 'https://vorgio.app/api/v1/invoices/'.VORGIO_TEST_ORPHAN_ID.'/cancel'),
        vorgio_test_invoice_list([vorgio_test_listed_invoice(708)]),
        vorgio_test_storno_created(),
    ]);
    $order = vorgio_test_orphan_order(708);
    $reconciler = new OrphanReconciler();

    $reconciler->run(708);
    $reconciler->run(708, 2);

    expect($history)->toHaveCount(7)
        ->and($history[6]['request']->getHeaderLine('Idempotency-Key'))->toBe($history[1]['request']->getHeaderLine('Idempotency-Key'))
        ->and((string) $history[6]['request']->getBody())->toBe((string) $history[1]['request']->getBody())
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe('');
});

it('skips an invoice it cancelled before and cancels the newer one under its own key', function () {
    $newer = '0193f7b0-5555-7e1f-8a9b-1c2d3e4f5a6b';
    $history = vorgio_test_mock_sdk([
        vorgio_test_invoice_list([
            vorgio_test_listed_invoice(709),
            vorgio_test_listed_invoice(709, ['id' => $newer, 'number' => '2026-0050']),
        ]),
        vorgio_test_storno_created(),
    ]);
    $order = vorgio_test_orphan_order(709);
    $order->update_meta_data(OrphanReconciler::META_CANCELLED_INVOICE_IDS, VORGIO_TEST_ORPHAN_ID);

    (new OrphanReconciler())->run(709);

    expect($history)->toHaveCount(2)
        ->and($history[1]['request']->getUri()->getPath())->toBe('/api/v1/invoices/'.$newer.'/cancel')
        ->and($history[1]['request']->getHeaderLine('Idempotency-Key'))
        ->toBe((new OperationDerivation(VORGIO_TEST_ORPHAN_OPERATION_ID))->idempotencyKey('invoice.cancel:'.$newer))
        ->and($order->get_meta(OrphanReconciler::META_CANCELLED_INVOICE_IDS))->toBe(VORGIO_TEST_ORPHAN_ID.','.$newer)
        ->and(vorgio_test_note_texts($order))->toContain(
            'Vorgio invoice 2026-0050 was cancelled: a checkout attempt of this order created it, but its answer was lost and the order failed.',
        );
});

it('asks the merchant to check the order when a retry took the invoice over during the cancel', function () {
    $order = vorgio_test_orphan_order(710);
    $history = vorgio_test_mock_sdk([
        vorgio_test_invoice_list([vorgio_test_listed_invoice(710)]),
        static function (RequestInterface $request) use ($order): Response {
            // A checkout retry replays the first attempt and takes the invoice over.
            $order->update_meta_data(CheckoutHandler::META_INVOICE_ID, VORGIO_TEST_ORPHAN_ID);
            $order->delete_meta_data(CheckoutHandler::META_CHECKOUT_PAYLOAD);
            $order->update_status('on-hold');

            return vorgio_test_storno_created();
        },
    ]);

    (new OrphanReconciler())->run(710);

    expect($history)->toHaveCount(2)
        ->and($order->get_status())->toBe('on-hold')
        ->and($order->get_meta(CheckoutHandler::META_INVOICE_ID))->toBe(VORGIO_TEST_ORPHAN_ID)
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe(VORGIO_TEST_ORPHAN_OPERATION_ID)
        ->and(vorgio_test_note_texts($order))->toBe([
            'Please check this order: Vorgio invoice 2026-0042 was cancelled by the clean-up of a failed checkout attempt '
            .'while a retry of this order took it over. The order now refers to a cancelled invoice.',
        ])
        ->and($order->get_saved_meta()[array_key_last($order->get_saved_meta())][CheckoutHandler::META_INVOICE_ID] ?? null)
        ->toBe(VORGIO_TEST_ORPHAN_ID);
});

it('never cancels a paid invoice and tells the merchant the customer paid, once', function () {
    $history = vorgio_test_mock_sdk([
        vorgio_test_invoice_list([vorgio_test_listed_invoice(712, ['paid_at' => '2026-12-20'])]),
        vorgio_test_invoice_list([vorgio_test_listed_invoice(712, ['paid_at' => '2026-12-20'])]),
    ]);
    $order = vorgio_test_orphan_order(712);
    $payload = $order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD);
    $reconciler = new OrphanReconciler();

    $reconciler->run(712);
    $reconciler->run(712, 2);

    expect($history)->toHaveCount(2)
        ->and($history[0]['request']->getMethod())->toBe('GET')
        ->and($history[1]['request']->getMethod())->toBe('GET')
        ->and(vorgio_test_note_texts($order))->toBe([VORGIO_TEST_PAID_NOTE])
        ->and($order->get_meta(OrphanReconciler::META_CANCELLED_INVOICE_IDS))->toBe('')
        ->and($order->get_meta(OrphanReconciler::META_NOTED_PAID_INVOICE_IDS))->toBe(VORGIO_TEST_ORPHAN_ID)
        // Kept: a retry of the order takes the paid invoice over instead of billing again.
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe(VORGIO_TEST_ORPHAN_OPERATION_ID)
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->toBe($payload)
        ->and($order->get_status())->toBe('failed')
        ->and(vorgio_test_log_messages())->not->toContain('Orphan check found no invoice.')
        ->and(implode("\n", vorgio_test_log_messages()))->not->toContain('Jane Doe');
});

it('cancels the open invoice next to a paid one and keeps the operation id', function () {
    $paid = '0193f7b0-6666-7e1f-8a9b-1c2d3e4f5a6b';
    $history = vorgio_test_mock_sdk([
        vorgio_test_invoice_list([
            vorgio_test_listed_invoice(713, ['id' => $paid, 'number' => '2026-0051', 'paid_at' => '2026-12-20']),
            vorgio_test_listed_invoice(713, ['paid_at' => null]),
        ]),
        vorgio_test_storno_created(),
    ]);
    $order = vorgio_test_orphan_order(713);

    (new OrphanReconciler())->run(713);

    expect($history)->toHaveCount(2)
        ->and($history[1]['request']->getUri()->getPath())->toBe('/api/v1/invoices/'.VORGIO_TEST_ORPHAN_ID.'/cancel')
        ->and($order->get_meta(OrphanReconciler::META_CANCELLED_INVOICE_IDS))->toBe(VORGIO_TEST_ORPHAN_ID)
        ->and($order->get_meta(OrphanReconciler::META_NOTED_PAID_INVOICE_IDS))->toBe($paid)
        ->and(vorgio_test_note_texts($order))->toBe([
            str_replace('2026-0042', '2026-0051', VORGIO_TEST_PAID_NOTE),
            VORGIO_TEST_CANCELLED_NOTE,
        ])
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe(VORGIO_TEST_ORPHAN_OPERATION_ID);
});

it('asks the merchant to check by hand and looks nothing up for a payload stored before 1.0.2', function (string $payload) {
    $history = vorgio_test_mock_sdk([vorgio_test_invoice_list([vorgio_test_listed_invoice(714)])]);
    $order = vorgio_test_orphan_order(714);
    $order->update_meta_data(CheckoutHandler::META_CHECKOUT_PAYLOAD, $payload);
    $reconciler = new OrphanReconciler();

    $reconciler->run(714);
    $reconciler->run(714);

    expect($history)->toHaveCount(0)
        ->and(vorgio_test_note_texts($order))->toBe([
            'A checkout attempt of this order may have created a Vorgio invoice, but its answer was lost and the order failed. '
            .'The attempt started before an update of Vorgio for WooCommerce, so its invoice cannot be told apart from invoices '
            .'of other orders with the same order ID and was not cancelled. Please check in Vorgio whether this order has an open '
            .'invoice and cancel it by hand.',
        ])
        ->and($order->get_meta(CheckoutHandler::META_CHECKOUT_PAYLOAD))->toBe('')
        ->and($order->get_meta(CheckoutHandler::META_OPERATION_ID))->toBe(VORGIO_TEST_ORPHAN_OPERATION_ID)
        ->and($order->get_meta(OrphanReconciler::META_CANCELLED_INVOICE_IDS))->toBe('')
        ->and(implode("\n", vorgio_test_log_messages()))->not->toContain('Jane Doe');
})->with([
    'no operation id in the metadata' => fn () => json_encode([
        'operation_id' => VORGIO_TEST_ORPHAN_OPERATION_ID,
        'payload' => ['client' => ['name' => 'Jane Doe'], 'metadata' => ['wc_order_id' => 714, 'source' => 'vorgio-for-woocommerce']],
    ], JSON_THROW_ON_ERROR),
    'no metadata' => fn () => json_encode([
        'operation_id' => VORGIO_TEST_ORPHAN_OPERATION_ID,
        'payload' => ['client' => ['name' => 'Jane Doe']],
    ], JSON_THROW_ON_ERROR),
    'unreadable' => fn () => '{"operation_id":',
]);
