const matrices = document.querySelectorAll( '.pkiw-recipe-matrix' );

for ( const matrix of matrices ) {
	const toolbar = matrix.querySelector( '.pkiw-recipe-matrix__toolbar' );
	if ( ! toolbar ) {
		continue;
	}

	const buttons = toolbar.querySelectorAll( '.pkiw-recipe-matrix__toggle' );
	const status = toolbar.querySelector( '[data-pkiw-matrix-status]' );

	for ( const button of buttons ) {
		button.addEventListener( 'click', () => {
			if ( matrix.dataset.activeView === button.dataset.view ) {
				return;
			}

			for ( const toggle of buttons ) {
				const active = toggle === button;
				const panel = document.getElementById(
					toggle.getAttribute( 'aria-controls' )
				);
				toggle.setAttribute( 'aria-pressed', String( active ) );
				panel.hidden = ! active;
			}

			matrix.dataset.activeView = button.dataset.view;
			status.textContent = button.dataset.status;
		} );
	}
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
		const jump = link?.hash.match(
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
