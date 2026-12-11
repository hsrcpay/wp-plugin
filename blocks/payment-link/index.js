/**
 * Editor side of the "HSRC Pay payment button" block. Plain script on the WordPress globals, no build step.
 * The front end is rendered by PHP (PaymentLinks::renderBlock).
 */
(function (wp) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el, useEffect, useState } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, TextControl, Notice, Spinner } = wp.components;
	const { __ } = wp.i18n;
	const ServerSideRender = wp.serverSideRender;
	const apiFetch = wp.apiFetch;

	function Edit({ attributes, setAttributes }) {
		const [links, setLinks] = useState(null);
		const [error, setError] = useState('');

		useEffect(() => {
			apiFetch({ path: '/hsrcpay/v1/payment-links' })
				.then(setLinks)
				.catch((failure) => setError(failure && failure.message ? failure.message : __('Could not load payment links.', 'hsrcpay')));
		}, []);

		const options = [{ value: '', label: __('Choose a payment link', 'hsrcpay') }].concat(
			(links || []).map((link) => ({ value: link.id, label: link.name + ' (' + link.currency + ')' })),
		);

		return el(
			'div',
			useBlockProps(),
			el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __('Payment link', 'hsrcpay') },
					error ? el(Notice, { status: 'error', isDismissible: false }, error) : null,
					links === null && !error ? el(Spinner) : null,
					el(SelectControl, {
						label: __('Payment link', 'hsrcpay'),
						value: attributes.linkId,
						options,
						onChange: (linkId) => setAttributes({ linkId }),
					}),
					el(TextControl, {
						label: __('Button label', 'hsrcpay'),
						value: attributes.label,
						placeholder: __('Pay now', 'hsrcpay'),
						onChange: (label) => setAttributes({ label }),
					}),
				),
			),
			el(ServerSideRender, { block: 'hsrcpay/payment-link', attributes }),
		);
	}

	registerBlockType('hsrcpay/payment-link', { edit: Edit, save: () => null });
})(window.wp);
