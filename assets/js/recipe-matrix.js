const matrices = document.querySelectorAll( '.pkiw-recipe-matrix' );

for ( const matrix of matrices ) {
	const toolbar = matrix.querySelector( '.pkiw-recipe-matrix__toolbar' );
	if ( ! toolbar ) {
		continue;
	}

	const buttons = Array.from(
		toolbar.querySelectorAll( '.pkiw-recipe-matrix__toggle' )
	);
	const status = toolbar.querySelector( '[data-pkiw-matrix-status]' );

	const selectView = ( button, announce ) => {
		for ( const toggle of buttons ) {
			const active = toggle === button;
			const panel = document.getElementById(
				toggle.getAttribute( 'aria-controls' )
			);
			toggle.setAttribute( 'aria-checked', String( active ) );
			toggle.tabIndex = active ? 0 : -1;
			panel.hidden = ! active;
		}

		matrix.dataset.activeView = button.dataset.view;
		if ( announce ) {
			status.textContent = button.dataset.status;
		}
	};

	for ( const button of buttons ) {
		button.addEventListener( 'click', () => {
			if ( matrix.dataset.activeView !== button.dataset.view ) {
				selectView( button, true );
			}
		} );
	}

	toolbar.addEventListener( 'keydown', ( event ) => {
		const index = buttons.indexOf( event.target );
		const offset = {
			ArrowRight: 1,
			ArrowDown: 1,
			ArrowLeft: -1,
			ArrowUp: -1,
		}[ event.key ];
		if ( index === -1 || ! offset ) {
			return;
		}

		event.preventDefault();
		const next =
			buttons[ ( index + offset + buttons.length ) % buttons.length ];
		selectView( next, true );
		next.focus();
	} );

	selectView( buttons[ 0 ], false );
	toolbar.hidden = false;
}

document.addEventListener(
	'click',
	( event ) => {
		if (
			event.defaultPrevented ||
			event.button !== 0 ||
			event.altKey ||
			event.ctrlKey ||
			event.metaKey ||
			event.shiftKey
		) {
			return;
		}

		const link = event.target.closest( 'a[href]' );
		if ( ! ( link instanceof window.HTMLAnchorElement ) ) {
			return;
		}
		const jump = link.hash.match(
			/^#recipe-(\d+)-(ingredients|instructions)$/
		);
		if (
			! jump ||
			link.origin !== window.location.origin ||
			link.pathname !== window.location.pathname ||
			link.search !== window.location.search
		) {
			return;
		}

		const target = document.getElementById( jump[ 0 ].slice( 1 ) );
		const matrix = target?.closest( '.pkiw-recipe-matrix' );
		if (
			matrix?.dataset.activeView !== 'matrix' ||
			! target.closest( '.pkiw-recipe-matrix__classic[hidden]' )
		) {
			return;
		}

		const region = matrix.querySelector( '.pkiw-recipe-matrix__scroll' );
		event.preventDefault();
		event.stopPropagation();
		region.focus( { preventScroll: true } );
		region.scrollIntoView( {
			behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' )
				.matches
				? 'instant'
				: 'smooth',
			block: 'start',
		} );
	},
	true
);
