/**
 * AWT: links and AWT blocks in a Cover are readable in the editor, as on the
 * page (inc/core-cover.php, which says why).
 *
 * The Cover itself gets the light scope through a filter on its class. The box
 * around its content is WordPress's, and no filter reaches its class, so this
 * adds the scope to the element and puts it back when WordPress rewrites it.
 * `is-light` is read from the Cover's own element, where WordPress keeps it up
 * to date while the author changes the picture or the overlay.
 *
 * Hand-written with the wp.* globals, like breadcrumb-editor.js.
 * @param {Object} wp The global wp object.
 */
(function (wp) {
	if (
		!wp ||
		!wp.hooks ||
		!wp.compose ||
		!wp.element ||
		!wp.data ||
		!window.awtCover
	) {
		return;
	}

	const el = wp.element.createElement;
	const { scopes, pageColors, varies } = window.awtCover;
	const COVER_CLASS = 'awt-cover';
	const CONTENT_CLASS = 'awt-cover-content';
	const SCOPES = ['cds--white', 'cds--g10', 'cds--g90', 'cds--g100'];

	// The block's element, in the canvas's frame or, when the editor has no
	// frame, in the page.
	const findBlock = (clientId) => {
		const frame = document.querySelector('iframe[name="editor-canvas"]');
		const id = 'block-' + clientId;
		return (
			frame?.contentDocument?.getElementById(id) ||
			document.getElementById(id)
		);
	};

	// An author's own scope class on the Cover already decides.
	const hasOwnScope = (className) =>
		(className || '').split(' ').some((name) => SCOPES.includes(name));

	// The scope the content should carry, or null to leave it alone.
	const scopeFor = (cover, { overlayColor, className }) => {
		const light = cover.classList.contains('is-light');
		if (
			!cover.classList.contains('wp-block-cover') ||
			hasOwnScope(className) ||
			(light &&
				!cover.classList.contains(COVER_CLASS) &&
				pageColors.includes(overlayColor))
		) {
			return null;
		}
		return 'cds--' + (light ? scopes.light : scopes.dark);
	};

	const apply = (cover, attributes) => {
		const content = cover.querySelector(
			':scope > .wp-block-cover__inner-container'
		);
		if (!content) {
			return null;
		}
		const scope = scopeFor(cover, attributes);
		const wanted = scope ? [CONTENT_CLASS, scope] : [];
		// Only when it differs: a change here calls the observer again.
		[CONTENT_CLASS, ...SCOPES].forEach((name) => {
			const want = wanted.includes(name);
			if (content.classList.contains(name) !== want) {
				content.classList.toggle(name, want);
			}
		});
		return content;
	};

	const CoverScope = ({ clientId, attributes }) => {
		// After every render, not once: WordPress draws a new element when the
		// placeholder gives way to the Cover.
		wp.element.useEffect(() => {
			const cover = findBlock(clientId);
			if (!cover) {
				return undefined;
			}
			const watch = { attributes: true, attributeFilter: ['class'] };
			const Observer = cover.ownerDocument.defaultView.MutationObserver;
			const observer = new Observer(() => start());
			// The content's box can come later than the Cover, so what is
			// watched is set again on every change.
			const start = () => {
				observer.disconnect();
				const content = apply(cover, attributes);
				observer.observe(cover, { ...watch, childList: true });
				if (content) {
					observer.observe(content, watch);
				}
			};
			start();
			return () => observer.disconnect();
		});
		return null;
	};

	// The Cover: the light scope, unless it is in a Section with a theme of its
	// own (`in_themed_section()` on the page).
	const CoverBlock = ({ BlockListBlock, ...props }) => {
		const inThemedSection = wp.data.useSelect(
			(select) => {
				const { getBlockParentsByBlockName, getBlockAttributes } =
					select('core/block-editor');
				return getBlockParentsByBlockName(
					props.clientId,
					'awt/section'
				).some((id) => {
					const { themeScope } = getBlockAttributes(id) || {};
					return !!themeScope && themeScope !== 'inherit';
				});
			},
			[props.clientId]
		);
		if (inThemedSection || hasOwnScope(props.attributes.className)) {
			return el(BlockListBlock, props);
		}
		return el(BlockListBlock, {
			...props,
			className: [props.className, COVER_CLASS, 'cds--' + scopes.light]
				.filter(Boolean)
				.join(' '),
		});
	};

	if (varies) {
		wp.hooks.addFilter(
			'editor.BlockListBlock',
			'awt/cover-light-page-colors',
			wp.compose.createHigherOrderComponent(
				(BlockListBlock) => (props) =>
					props.name === 'core/cover'
						? el(CoverBlock, { ...props, BlockListBlock })
						: el(BlockListBlock, props),
				'withAwtCoverColors'
			)
		);
	}

	wp.hooks.addFilter(
		'editor.BlockEdit',
		'awt/cover-scope',
		wp.compose.createHigherOrderComponent(
			(BlockEdit) => (props) =>
				props.name === 'core/cover'
					? el(
							wp.element.Fragment,
							null,
							el(BlockEdit, props),
							el(CoverScope, {
								clientId: props.clientId,
								attributes: props.attributes,
							})
						)
					: el(BlockEdit, props),
			'withAwtCoverScope'
		)
	);
})(window.wp);
