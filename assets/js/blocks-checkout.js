/**
 * "Pay by invoice (Vorgio)" in the Cart and Checkout blocks.
 *
 * Plain script, no build step. Title and description come from the gateway
 * settings through `wc.wcSettings` (filled by
 * Vorgio\WooCommerce\Blocks\PaymentMethodType::get_payment_method_data(),
 * already translated server-side), so the script carries no strings of its
 * own. Both are rendered as text, never as HTML: a merchant-entered
 * `<script>` shows up as text. Whether the cart can be invoiced (EUR, taxes
 * an invoice can show) is decided server-side by Gateway::is_available(); the Store API
 * leaves the method out when it does not hold.
 */
( function ( wc, wp ) {
	'use strict';

	var registerPaymentMethod = wc.wcBlocksRegistry.registerPaymentMethod;
	var getSetting = wc.wcSettings.getSetting;
	var createElement = wp.element.createElement;
	var decodeEntities = wp.htmlEntities.decodeEntities;

	/** Matches Gateway::ID; the data arrives under `<name>_data`. */
	var NAME = 'vorgio';

	var data = getSetting( NAME + '_data', {} );
	var title = decodeEntities( data.title || '' );
	var description = decodeEntities( data.description || '' );

	/**
	 * The text under the radio button, as a text node; line breaks entered in
	 * the setting stay visible.
	 *
	 * @return {Object} The description element.
	 */
	function Content() {
		return createElement(
			'div',
			{ className: 'vorgio-blocks-description', style: { whiteSpace: 'pre-line' } },
			description
		);
	}

	/**
	 * The radio button's label, as a text node.
	 *
	 * @return {Object} The label element.
	 */
	function Label() {
		return createElement( 'span', { className: 'vorgio-blocks-label' }, title );
	}

	registerPaymentMethod( {
		name: NAME,
		label: createElement( Label ),
		ariaLabel: title,
		content: createElement( Content ),
		edit: createElement( Content ),
		canMakePayment: function () {
			return true;
		},
		// Missing features fall back to WooCommerce's default, `products`.
		supports: {
			features: data.supports,
		},
	} );
} )( window.wc, window.wp );
