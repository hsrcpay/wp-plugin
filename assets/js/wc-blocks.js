/**
 * Registers HSRC Pay in the WooCommerce Cart and Checkout blocks. The shopper is redirected to the hosted checkout
 * after placing the order, so the block only shows the title and description.
 */
(function (wc, wp) {
	const settings = wc.wcSettings.getSetting('hsrcpay_data', {});
	const { createElement: el } = wp.element;
	const { decodeEntities } = wp.htmlEntities;
	const { __ } = wp.i18n;

	const title = decodeEntities(settings.title || '') || __('HSRC Pay', 'hsrcpay');
	const Content = () => el('div', null, decodeEntities(settings.description || ''));

	wc.wcBlocksRegistry.registerPaymentMethod({
		name: 'hsrcpay',
		label: el('span', null, title),
		ariaLabel: title,
		content: el(Content),
		edit: el(Content),
		canMakePayment: () => true,
		supports: { features: settings.supports || ['products'] },
	});
})(window.wc, window.wp);
