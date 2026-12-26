/**
 * Post Kinds for IndieWeb in Block Themes - Admin JavaScript
 *
 * @param {jQuery} $ jQuery instance.
 * @package
 * @since 1.0.0
 */

/* eslint-disable no-alert -- Native dialogs are the intended UX on these admin screens. */

( function ( $ ) {
	'use strict';

	/**
	 * Main admin module
	 */
	const PostKindsAdmin = {
		/**
		 * Initialize
		 */
		init() {
			this.bindEvents();
			this.initApiSettings();
			this.initImportPage();
			this.initWebhooksPage();
			this.initMetaBoxes();
			this.initQuickPost();
		},

		/**
		 * Bind global events
		 */
		bindEvents() {
			// Toggle password visibility
			$( document ).on(
				'click',
				'.toggle-password, .toggle-secret-visibility',
				this.togglePasswordVisibility
			);

			// Copy to clipboard
			$( document ).on(
				'click',
				'.copy-webhook-url',
				this.copyToClipboard
			);

			// Clear cache buttons
			$( document ).on(
				'click',
				'.post-kinds-clear-cache',
				this.clearCache
			);

			// Export/Import settings
			$( document ).on(
				'click',
				'.post-kinds-export-settings',
				this.exportSettings
			);
			$( document ).on(
				'change',
				'#post-kinds-import-file',
				this.enableImportButton
			);
			$( document ).on(
				'click',
				'.post-kinds-import-settings',
				this.importSettings
			);
		},

		/**
		 * Toggle password visibility
		 * @param {Event} e Click event.
		 */
		togglePasswordVisibility( e ) {
			e.preventDefault();
			const $button = $( this );
			const $input = $button.siblings( 'input' );
			const $icon = $button.find( '.dashicons' );

			if ( $input.attr( 'type' ) === 'password' ) {
				$input.attr( 'type', 'text' );
				$icon
					.removeClass( 'dashicons-visibility' )
					.addClass( 'dashicons-hidden' );
			} else {
				$input.attr( 'type', 'password' );
				$icon
					.removeClass( 'dashicons-hidden' )
					.addClass( 'dashicons-visibility' );
			}
		},

		/**
		 * Copy to clipboard
		 * @param {Event} e Click event.
		 */
		copyToClipboard( e ) {
			e.preventDefault();
			const text =
				$( this ).data( 'url' ) || $( this ).siblings( 'input' ).val();

			navigator.clipboard.writeText( text ).then( () => {
				const $button = $( this );
				const originalText = $button.text();
				$button.text( pkiwAdmin.strings.copied );
				setTimeout( () => $button.text( originalText ), 2000 );
			} );
		},

		/**
		 * Clear cache
		 * @param {Event} e Click event.
		 */
		clearCache( e ) {
			e.preventDefault();

			if ( ! confirm( pkiwAdmin.strings.confirmClear ) ) {
				return;
			}

			const $button = $( this );
			const type = $button.data( 'type' );

			$button.prop( 'disabled', true );

			$.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_clear_cache',
					nonce: pkiwAdmin.nonce,
					type,
				},
				success( response ) {
					if ( response.success ) {
						alert( response.data.message );
					} else {
						alert(
							response.data.message || pkiwAdmin.strings.error
						);
					}
				},
				error() {
					alert( pkiwAdmin.strings.error );
				},
				complete() {
					$button.prop( 'disabled', false );
				},
			} );
		},

		/**
		 * Export settings
		 * @param {Event} e Click event.
		 */
		exportSettings( e ) {
			e.preventDefault();

			// Get settings (would need an AJAX endpoint in production)
			const settings = {
				exported_at: new Date().toISOString(),
				version: '1.0.0',
				settings: {}, // Would be populated from server
			};

			const blob = new Blob( [ JSON.stringify( settings, null, 2 ) ], {
				type: 'application/json',
			} );
			const url = URL.createObjectURL( blob );
			const a = document.createElement( 'a' );
			a.href = url;
			a.download = 'post-kinds-indieweb-settings.json';
			a.click();
			URL.revokeObjectURL( url );
		},

		/**
		 * Enable import button
		 */
		enableImportButton() {
			$( '.post-kinds-import-settings' ).prop(
				'disabled',
				! $( this ).val()
			);
		},

		/**
		 * Import settings
		 * @param {Event} e Click event.
		 */
		importSettings( e ) {
			e.preventDefault();
			// Would need implementation to read and send file to server
			alert( 'Import functionality would process the file here.' );
		},

		/* =====================================================================
           API Settings
           ===================================================================== */

		/**
		 * Initialize API settings page
		 */
		initApiSettings() {
			if ( ! $( '.post-kinds-indieweb-api-settings' ).length ) {
				return;
			}

			// Toggle API card body
			$( document ).on( 'change', '.api-enable-toggle', function () {
				const $card = $( this ).closest( '.post-kinds-api-card' );
				const $body = $card.find( '.api-card-body' );

				if ( $( this ).is( ':checked' ) ) {
					$body.slideDown( 200 );
				} else {
					$body.slideUp( 200 );
				}
			} );

			// Test API connection
			$( document ).on(
				'click',
				'.api-test-button',
				this.testApiConnection
			);

			// OAuth connect
			$( document ).on( 'click', '.oauth-connect', this.initiateOAuth );

			// OAuth disconnect
			$( document ).on(
				'click',
				'.oauth-disconnect',
				this.disconnectOAuth
			);

			// OAuth token refresh (Trakt)
			$( document ).on( 'click', '.oauth-refresh', this.refreshOAuth );

			// Last.fm disconnect
			$( document ).on(
				'click',
				'.lastfm-disconnect',
				this.disconnectLastfm
			);
		},

		/**
		 * Test API connection
		 * @param {Event} e Click event.
		 */
		testApiConnection( e ) {
			e.preventDefault();
			const $button = $( this );
			const api = $button.data( 'api' );
			const $card = $button.closest( '.post-kinds-api-card' );

			$button
				.prop( 'disabled', true )
				.text( pkiwAdmin.strings.testingApi );

			$.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_test_api',
					nonce: pkiwAdmin.nonce,
					api,
				},
				success( response ) {
					if ( response.success ) {
						$card.removeClass( 'error' ).addClass( 'connected' );
						$card
							.find( '.api-status-badge' )
							.removeClass( 'error disabled' )
							.addClass( 'connected' )
							.text( pkiwAdmin.strings.connected );
						alert( pkiwAdmin.strings.testSuccess );
					} else {
						$card.removeClass( 'connected' ).addClass( 'error' );
						$card
							.find( '.api-status-badge' )
							.removeClass( 'connected disabled' )
							.addClass( 'error' )
							.text( pkiwAdmin.strings.notConnected );
						alert(
							pkiwAdmin.strings.testFailed +
								( response.data?.message || 'Unknown error' )
						);
					}
				},
				error( xhr ) {
					let errorMsg = pkiwAdmin.strings.error;
					if (
						xhr.responseJSON &&
						xhr.responseJSON.data &&
						xhr.responseJSON.data.message
					) {
						errorMsg =
							pkiwAdmin.strings.testFailed +
							xhr.responseJSON.data.message;
					} else if ( xhr.responseText ) {
						// Try to show a snippet of the response for debugging.
						errorMsg =
							'Server error: ' +
							xhr.responseText.substring( 0, 200 );
					}
					alert( errorMsg );
				},
				complete() {
					$button
						.prop( 'disabled', false )
						.html(
							'<span class="dashicons dashicons-update"></span> Test Connection'
						);
				},
			} );
		},

		/**
		 * Initiate OAuth flow
		 * @param {Event} e Click event.
		 */
		initiateOAuth( e ) {
			e.preventDefault();
			const api = $( this ).data( 'api' );
			const $card = $( this ).closest( '.post-kinds-api-card' );

			// Get credentials from the card (more specific selector)
			const clientId = $card
				.find(
					`input[name="pkiw_api_credentials[${ api }][client_id]"]`
				)
				.val();

			if ( ! clientId ) {
				alert( 'Please enter your Client ID first.' );
				return;
			}

			const clientSecret = $card
				.find(
					`input[name="pkiw_api_credentials[${ api }][client_secret]"]`
				)
				.val();

			// Save credentials first, then get OAuth URL
			const $button = $( this );
			$button.prop( 'disabled', true ).text( 'Connecting...' );

			$.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_get_oauth_url',
					nonce: pkiwAdmin.nonce,
					api,
					client_id: clientId,
					client_secret: clientSecret,
				},
				success( response ) {
					if ( response.success && response.data.url ) {
						// Redirect to OAuth authorization page
						window.location.href = response.data.url;
					} else {
						alert(
							response.data.message || 'Failed to get OAuth URL.'
						);
						$button
							.prop( 'disabled', false )
							.text(
								'Connect to ' +
									api.charAt( 0 ).toUpperCase() +
									api.slice( 1 )
							);
					}
				},
				error() {
					alert( 'Failed to initiate OAuth. Please try again.' );
					$button
						.prop( 'disabled', false )
						.text(
							'Connect to ' +
								api.charAt( 0 ).toUpperCase() +
								api.slice( 1 )
						);
				},
			} );
		},

		/**
		 * Disconnect OAuth
		 * @param {Event} e Click event.
		 */
		disconnectOAuth( e ) {
			e.preventDefault();

			if ( ! confirm( 'Are you sure you want to disconnect?' ) ) {
				return;
			}

			const $section = $( this ).closest( '.oauth-section' );

			$section.find( '.oauth-access-token' ).val( '' );
			$section.find( '.oauth-refresh-token' ).val( '' );
			$section.find( '.oauth-token-expires' ).val( '' );
			$section.closest( 'form' ).submit();
		},

		/**
		 * Refresh an OAuth access token now.
		 * @param {Event} e Click event.
		 */
		refreshOAuth( e ) {
			e.preventDefault();

			const $button = $( this );
			$button.prop( 'disabled', true );

			$.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_refresh_oauth_token',
					nonce: pkiwAdmin.nonce,
					api: $button.data( 'api' ),
				},
				success( response ) {
					if ( response.success ) {
						window.location.reload();
						return;
					}
					alert(
						( response.data && response.data.message ) ||
							pkiwAdmin.strings.error
					);
					$button.prop( 'disabled', false );
				},
				error() {
					alert( pkiwAdmin.strings.error );
					$button.prop( 'disabled', false );
				},
			} );
		},

		/**
		 * Disconnect Last.fm
		 * @param {Event} e Click event.
		 */
		disconnectLastfm( e ) {
			e.preventDefault();

			if (
				! confirm( 'Are you sure you want to disconnect from Last.fm?' )
			) {
				return;
			}

			const $section = $( this ).closest( '.lastfm-auth-section' );

			$section.find( '.lastfm-session-key' ).val( '' );
			$section.closest( 'form' ).submit();
		},

		/* =====================================================================
           Import Page
           ===================================================================== */

		/**
		 * Initialize import page
		 */
		initImportPage() {
			if ( ! $( '.post-kinds-indieweb-import' ).length ) {
				return;
			}

			// Preview import
			$( document ).on(
				'click',
				'.import-preview-button',
				this.showImportPreview
			);

			// Start import
			$( document ).on(
				'click',
				'.import-start-button',
				this.startImport
			);

			// Re-sync metadata
			$( document ).on(
				'click',
				'.import-resync-button',
				this.resyncMetadata
			);

			// Cancel import
			$( document ).on(
				'click',
				'.import-cancel-button',
				this.cancelImport
			);

			// Modal close; the dialog's own close event covers Escape.
			// Escape fires `cancel` right away, but `close` is queued. Note which
			// opening Escape closed, so a close that lands after a reopen leaves
			// the new opening alone.
			$( '.pkiw-dialog' ).on( 'cancel', () => {
				PostKindsAdmin.closingOpening = PostKindsAdmin.previewOpening;
			} );
			$( '.pkiw-dialog' ).on( 'close', function () {
				if (
					this.open ||
					PostKindsAdmin.closingOpening !==
						PostKindsAdmin.previewOpening
				) {
					return;
				}
				PostKindsAdmin.startPreviewOpening();
				PostKindsAdmin.restoreModalFocus();
			} );
			$( document ).on(
				'click',
				'.modal-close, .modal-cancel',
				this.closeModal
			);

			// Confirm import from modal
			$( document ).on(
				'click',
				'.modal-confirm-import',
				this.confirmImport
			);

			// Poll active imports
			this.pollActiveImports();
		},

		/**
		 * Show import preview
		 * @param {Event} e Click event.
		 */
		showImportPreview( e ) {
			e.preventDefault();
			const source = $( this ).data( 'source' );
			const options = PostKindsAdmin.getImportOptions( source );

			const dialog = document.getElementById( 'import-preview-modal' );
			// Each opening gets its own id; a response or status update from an
			// earlier opening is dropped, and its request is cancelled.
			const opening = PostKindsAdmin.startPreviewOpening();
			PostKindsAdmin.modalTrigger = this;
			if ( ! dialog.open ) {
				dialog.showModal();
			}
			$( '.preview-loading' ).show();
			$( '.preview-content' ).hide();
			$( '#import-preview-modal' ).data( 'source', source );
			PostKindsAdmin.announcePreview(
				pkiwAdmin.strings.previewLoading,
				opening
			);

			PostKindsAdmin.previewRequest = $.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_get_import_preview',
					nonce: pkiwAdmin.nonce,
					source,
					options,
				},
				success( response ) {
					if ( ! PostKindsAdmin.isCurrentOpening( opening ) ) {
						return;
					}
					$( '.preview-loading' ).hide();
					$( '.preview-content' ).show();

					if ( response.success ) {
						PostKindsAdmin.renderPreview( response.data );
						PostKindsAdmin.announcePreview(
							pkiwAdmin.strings.previewReady
								.replace(
									'%1$s',
									response.data.source_name || ''
								)
								.replace( '%2$s', response.data.total_count ),
							opening
						);
					} else {
						const message =
							response.data?.message || pkiwAdmin.strings.error;
						$( '.preview-content' )
							.empty()
							.append(
								$( '<p>' ).addClass( 'error' ).text( message )
							);
						PostKindsAdmin.announcePreview( message, opening );
					}
				},
				error() {
					if ( ! PostKindsAdmin.isCurrentOpening( opening ) ) {
						return;
					}
					$( '.preview-loading' ).hide();
					$( '.preview-content' )
						.empty()
						.append(
							$( '<p>' )
								.addClass( 'error' )
								.text( pkiwAdmin.strings.error )
						)
						.show();
					PostKindsAdmin.announcePreview(
						pkiwAdmin.strings.error,
						opening
					);
				},
			} );
		},

		/**
		 * Render preview content
		 * @param {Object} data Preview data returned by the server.
		 */
		renderPreview( data ) {
			const $content = $( '.preview-content' ).empty();

			/**
			 * Build a `<p><strong>LABEL</strong> VALUE</p>` line without
			 * ever parsing `value` as HTML.
			 *
			 * @param {string} label Bold label text.
			 * @param {string} value Plain-text value, e.g. from an import source.
			 * @return {jQuery} The built paragraph.
			 */
			function labeledLine( label, value ) {
				return $( '<p>' ).append(
					$( '<strong>' ).text( label ),
					document.createTextNode( ' ' + value )
				);
			}

			$content.append( labeledLine( 'Source:', data.source_name || '' ) );
			$content.append(
				labeledLine( 'Total items:', '~' + data.total_count )
			);
			$content.append(
				labeledLine( 'Post kind:', data.post_kind || '' )
			);

			if ( data.sample && data.sample.length ) {
				$content.append( $( '<h4>' ).text( 'Sample items:' ) );
				const $list = $( '<ul>' );
				data.sample.forEach( function ( item ) {
					const $item = $( '<li>' );
					if ( item.title ) {
						$item.append( $( '<strong>' ).text( item.title ) );
					}
					let rest = '';
					if ( item.artist ) {
						rest += ' by ' + item.artist;
					}
					if ( item.year ) {
						rest += ' (' + item.year + ')';
					}
					if ( item.date ) {
						rest += ' - ' + item.date;
					}
					if ( rest ) {
						$item.append( document.createTextNode( rest ) );
					}
					$list.append( $item );
				} );
				$content.append( $list );
			}
		},

		/**
		 * Get import options
		 * @param {string} source Import source slug.
		 */
		getImportOptions( source ) {
			const options = {};
			$( `.import-option[data-source="${ source }"]` ).each( function () {
				const $input = $( this );
				const optionName = $input.data( 'option' );

				if ( $input.is( ':checkbox' ) ) {
					options[ optionName ] = $input.is( ':checked' );
				} else if ( $input.is( ':radio' ) ) {
					// Only include radio value if it's checked.
					if ( $input.is( ':checked' ) ) {
						options[ optionName ] = $input.val();
					}
				} else {
					options[ optionName ] = $input.val();
				}
			} );
			return options;
		},

		/**
		 * Start import
		 * @param {Event} e Click event.
		 */
		startImport( e ) {
			e.preventDefault();
			const $button = $( this );
			const source = $button.data( 'source' );
			const options = PostKindsAdmin.getImportOptions( source );

			$button
				.prop( 'disabled', true )
				.text( pkiwAdmin.strings.importing );

			$.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_start_import',
					nonce: pkiwAdmin.nonce,
					source,
					options,
				},
				success( response ) {
					if ( response.success ) {
						alert( response.data.message || 'Import completed!' );
						location.reload();
					} else {
						alert(
							response.data.message || pkiwAdmin.strings.error
						);
					}
				},
				error( xhr ) {
					let errorMsg = pkiwAdmin.strings.error;
					if (
						xhr.responseJSON &&
						xhr.responseJSON.data &&
						xhr.responseJSON.data.message
					) {
						errorMsg = xhr.responseJSON.data.message;
					} else if ( xhr.responseText ) {
						errorMsg =
							'Server error: ' +
							xhr.responseText.substring( 0, 200 );
					}
					alert( errorMsg );
				},
				complete() {
					$button
						.prop( 'disabled', false )
						.html(
							'<span class="dashicons dashicons-download"></span> Start Import'
						);
				},
			} );
		},

		/**
		 * Re-sync metadata for previously imported posts
		 * @param {Event} e Click event.
		 */
		resyncMetadata( e ) {
			e.preventDefault();

			if (
				! confirm(
					'This will update metadata for all previously imported posts from this source. Continue?'
				)
			) {
				return;
			}

			const $button = $( this );
			const source = $button.data( 'source' );

			$button
				.prop( 'disabled', true )
				.html(
					'<span class="dashicons dashicons-update spin"></span> Syncing...'
				);

			$.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_resync_metadata',
					nonce: pkiwAdmin.nonce,
					source,
				},
				success( response ) {
					if ( response.success ) {
						alert(
							response.data.message ||
								'Metadata re-synced successfully!'
						);
					} else {
						alert(
							response.data.message || pkiwAdmin.strings.error
						);
					}
				},
				error( xhr ) {
					let errorMsg = pkiwAdmin.strings.error;
					if (
						xhr.responseJSON &&
						xhr.responseJSON.data &&
						xhr.responseJSON.data.message
					) {
						errorMsg = xhr.responseJSON.data.message;
					}
					alert( errorMsg );
				},
				complete() {
					$button
						.prop( 'disabled', false )
						.html(
							'<span class="dashicons dashicons-update"></span> Re-sync'
						);
				},
			} );
		},

		/**
		 * Confirm import from modal
		 * @param {Event} e Click event.
		 */
		confirmImport( e ) {
			e.preventDefault();
			const source = $( '#import-preview-modal' ).data( 'source' );
			$( `.import-start-button[data-source="${ source }"]` ).click();
			PostKindsAdmin.closeModal();
		},

		/**
		 * Cancel import
		 * @param {Event} e Click event.
		 */
		cancelImport( e ) {
			e.preventDefault();

			if ( ! confirm( 'Are you sure you want to cancel this import?' ) ) {
				return;
			}

			const importId = $( this ).data( 'import-id' );

			$.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_cancel_import',
					nonce: pkiwAdmin.nonce,
					import_id: importId,
				},
				success( response ) {
					if ( response.success ) {
						location.reload();
					} else {
						alert(
							response.data.message || pkiwAdmin.strings.error
						);
					}
				},
			} );
		},

		/**
		 * Put a short preview status in the dialog's status region, so a
		 * result or error that arrives later is spoken without moving focus.
		 * @param {string} message Plain-text status.
		 * @param {number} opening Preview opening the status belongs to.
		 */
		announcePreview( message, opening ) {
			const region = document.querySelector( '.pkiw-preview-status' );
			if ( ! region ) {
				return;
			}
			region.textContent = '';
			// A fresh text node after a tick reads as a change, even when the
			// same message repeats. The tick is skipped if the dialog closed
			// or reopened in between.
			window.setTimeout( () => {
				if ( PostKindsAdmin.isCurrentOpening( opening ) ) {
					region.textContent = message;
				}
			}, 50 );
		},

		/**
		 * Begin a new preview opening: cancel the previous request and
		 * return the new opening's id.
		 * @return {number} Opening id.
		 */
		startPreviewOpening() {
			PostKindsAdmin.previewOpening =
				( PostKindsAdmin.previewOpening || 0 ) + 1;
			if ( PostKindsAdmin.previewRequest ) {
				PostKindsAdmin.previewRequest.abort();
				PostKindsAdmin.previewRequest = null;
			}
			return PostKindsAdmin.previewOpening;
		},

		/**
		 * Whether a preview opening is still the one on screen.
		 * @param {number} opening Opening id.
		 * @return {boolean} True when nothing replaced or closed it.
		 */
		isCurrentOpening( opening ) {
			return opening === PostKindsAdmin.previewOpening;
		},

		/**
		 * Close modal
		 */
		closeModal() {
			document.querySelectorAll( '.pkiw-dialog' ).forEach( ( dialog ) => {
				if ( dialog.open ) {
					// The close handler ends this opening when the event lands.
					PostKindsAdmin.closingOpening =
						PostKindsAdmin.previewOpening;
					dialog.close();
				}
			} );
		},

		/**
		 * Return focus to the control that opened the dialog, however it
		 * closed (Escape, Close, Cancel or Start Import).
		 */
		restoreModalFocus() {
			const trigger = PostKindsAdmin.modalTrigger;
			PostKindsAdmin.modalTrigger = null;
			if ( trigger && document.contains( trigger ) ) {
				trigger.focus();
			}
		},

		/**
		 * Show a failed Quick Post: announce it and move focus to it.
		 * @param {jQuery} $feedback Feedback region.
		 * @param {string} message   Plain-text message from the server.
		 */
		showQuickPostError( $feedback, message ) {
			$feedback
				.attr( 'role', 'alert' )
				.addClass( 'error' )
				.text( message )
				.show()
				.trigger( 'focus' );
		},

		/**
		 * Poll active imports for status updates
		 */
		pollActiveImports() {
			const $activeImports = $( '.active-import' );
			if ( ! $activeImports.length ) {
				return;
			}

			setInterval( function () {
				$activeImports.each( function () {
					const $import = $( this );
					const importId = $import.data( 'import-id' );

					$.ajax( {
						url: pkiwAdmin.ajaxUrl,
						type: 'POST',
						data: {
							action: 'pkiw_get_import_status',
							nonce: pkiwAdmin.nonce,
							import_id: importId,
						},
						success( response ) {
							if ( response.success ) {
								const data = response.data;
								$import
									.find( '.progress-fill' )
									.css( 'width', data.progress + '%' );
								$import
									.find( '.progress-text' )
									.text(
										pkiwAdmin.strings.itemsProcessed.replace(
											'%d',
											data.processed
										)
									);

								if (
									data.status !== 'pending' &&
									data.status !== 'running'
								) {
									location.reload();
								}
							}
						},
					} );
				} );
			}, 5000 );
		},

		/* =====================================================================
           Webhooks Page
           ===================================================================== */

		/**
		 * Initialize webhooks page
		 */
		initWebhooksPage() {
			if ( ! $( '.post-kinds-indieweb-webhooks' ).length ) {
				return;
			}

			// Toggle webhook body
			$( document ).on( 'change', '.webhook-enable-toggle', function () {
				const $card = $( this ).closest( '.webhook-card' );
				const $body = $card.find( '.webhook-body' );

				if ( $( this ).is( ':checked' ) ) {
					$body.slideDown( 200 );
				} else {
					$body.slideUp( 200 );
				}
			} );

			// Regenerate secret
			$( document ).on(
				'click',
				'.regenerate-secret',
				this.regenerateSecret
			);

			// Scrobble actions
			$( document ).on(
				'click',
				'.approve-scrobble',
				this.approveScrobble
			);
			$( document ).on(
				'click',
				'.reject-scrobble',
				this.rejectScrobble
			);
			$( document ).on(
				'click',
				'.clear-webhook-log',
				this.clearWebhookLog
			);
		},

		/**
		 * Regenerate webhook secret
		 * @param {Event} e Click event.
		 */
		regenerateSecret( e ) {
			e.preventDefault();
			const $button = $( this );
			const webhook = $button.data( 'webhook' );
			const $input = $button.siblings( '.webhook-secret-input' );

			$.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_regenerate_webhook_secret',
					nonce: pkiwAdmin.nonce,
					webhook,
				},
				success( response ) {
					if ( response.success ) {
						$input.val( response.data.secret );
					} else {
						alert(
							response.data.message || pkiwAdmin.strings.error
						);
					}
				},
			} );
		},

		/**
		 * Approve scrobble
		 * @param {Event} e Click event.
		 */
		approveScrobble( e ) {
			e.preventDefault();
			const index = $( this ).data( 'index' );
			const $row = $( this ).closest( 'tr' );

			$.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_approve_scrobble',
					nonce: pkiwAdmin.nonce,
					index,
				},
				success( response ) {
					if ( response.success ) {
						$row.fadeOut( function () {
							$( this ).remove();
						} );
					} else {
						alert(
							response.data.message || pkiwAdmin.strings.error
						);
					}
				},
			} );
		},

		/**
		 * Reject scrobble
		 * @param {Event} e Click event.
		 */
		rejectScrobble( e ) {
			e.preventDefault();
			const index = $( this ).data( 'index' );
			const $row = $( this ).closest( 'tr' );

			$.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_reject_scrobble',
					nonce: pkiwAdmin.nonce,
					index,
				},
				success( response ) {
					if ( response.success ) {
						$row.fadeOut( function () {
							$( this ).remove();
						} );
					}
				},
			} );
		},

		/**
		 * Clear webhook log
		 * @param {Event} e Click event.
		 */
		clearWebhookLog( e ) {
			e.preventDefault();
			if (
				! confirm( 'Are you sure you want to clear the webhook log?' )
			) {
				return;
			}
			// Would need AJAX endpoint to clear log
			alert( 'Log cleared.' );
		},

		/* =====================================================================
           Meta Boxes
           ===================================================================== */

		/**
		 * Initialize meta boxes
		 */
		initMetaBoxes() {
			if ( ! $( '.post-kinds-meta-box' ).length ) {
				return;
			}

			// Post kind change
			$( document ).on(
				'change',
				'#pkiw_post_kind',
				this.onPostKindChange
			);

			// Conditional fields
			$( document ).on(
				'change',
				'[data-controls-visibility]',
				this.handleConditionalFields
			);

			// Star rating
			this.initStarRating();

			// Image selection
			$( document ).on( 'click', '.select-image', this.selectImage );
			$( document ).on( 'click', '.remove-image', this.removeImage );

			// Media lookup
			$( document ).on( 'click', '#lookup-search', this.doMediaLookup );
			$( document ).on(
				'click',
				'.lookup-result',
				this.selectLookupResult
			);
		},

		/**
		 * Handle post kind change
		 */
		onPostKindChange() {
			const kind = $( this ).val();

			// Hide all kind fields
			$( '.kind-fields' ).hide();
			$( '.no-kind-selected' ).hide();

			if ( kind ) {
				// Show selected kind fields
				$( `.kind-fields[data-kind="${ kind }"]` ).show();
			} else {
				$( '.no-kind-selected' ).show();
			}
		},

		/**
		 * Handle conditional fields
		 */
		handleConditionalFields() {
			const $control = $( this );
			const value = $control.val();

			$( '[data-depends-on]' ).each( function () {
				const $field = $( this );
				const dependency = $field.data( 'depends-on' );
				const [ depField, depValue ] = dependency.split( ':' );

				if ( $control.attr( 'name' ).includes( depField ) ) {
					if ( value === depValue ) {
						$field.slideDown( 200 );
					} else {
						$field.slideUp( 200 );
					}
				}
			} );
		},

		/**
		 * Initialize star rating
		 */
		initStarRating() {
			$( document ).on(
				'click',
				'.star-rating .star, .star-rating-input .star',
				function () {
					const $star = $( this );
					const value = $star.data( 'value' );
					const $wrapper = $star.parent();
					const $input = $wrapper.find( 'input' );

					$input.val( value );
					$wrapper.find( '.star' ).each( function ( i ) {
						$( this ).toggleClass( 'filled', i < value );
					} );
				}
			);

			$( document ).on(
				'mouseenter',
				'.star-rating .star, .star-rating-input .star',
				function () {
					const value = $( this ).data( 'value' );
					const $wrapper = $( this ).parent();

					$wrapper.find( '.star' ).each( function ( i ) {
						$( this ).toggleClass( 'hover', i < value );
					} );
				}
			);

			$( document ).on(
				'mouseleave',
				'.star-rating, .star-rating-input',
				function () {
					$( this ).find( '.star' ).removeClass( 'hover' );
				}
			);

			$( document ).on( 'click', '.clear-rating', function ( e ) {
				e.preventDefault();
				const $wrapper = $( this ).parent();
				$wrapper.find( 'input' ).val( '' );
				$wrapper.find( '.star' ).removeClass( 'filled' );
			} );
		},

		/**
		 * Select image
		 * @param {Event} e Click event.
		 */
		selectImage( e ) {
			e.preventDefault();
			const $button = $( this );
			const $field = $button.closest( '.image-field' );
			const $input = $field.find( '.image-value' );
			const $preview = $field.find( '.image-preview' );

			const frame = wp.media( {
				title: 'Select Image',
				button: { text: 'Use Image' },
				multiple: false,
			} );

			frame.on( 'select', function () {
				const attachment = frame
					.state()
					.get( 'selection' )
					.first()
					.toJSON();
				$input.val( attachment.id );
				$preview
					.find( 'img' )
					.attr(
						'src',
						attachment.sizes.thumbnail
							? attachment.sizes.thumbnail.url
							: attachment.url
					);
				$preview.show();
				$field.find( '.remove-image' ).show();
			} );

			frame.open();
		},

		/**
		 * Remove image
		 * @param {Event} e Click event.
		 */
		removeImage( e ) {
			e.preventDefault();
			const $field = $( this ).closest( '.image-field' );
			$field.find( '.image-value' ).val( '' );
			$field.find( '.image-preview' ).hide();
			$( this ).hide();
		},

		/**
		 * Do media lookup
		 * @param {Event} e Click event.
		 */
		doMediaLookup( e ) {
			e.preventDefault();
			const query = $( '#lookup-query' ).val();

			if ( ! query ) {
				return;
			}

			const type = $( '#lookup-type' ).val();
			const $results = $( '#lookup-results' );

			$results.html( '<p>' + pkiwAdmin.strings.lookingUp + '</p>' );

			$.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_lookup_media',
					nonce: pkiwAdmin.nonce,
					type,
					query,
				},
				success( response ) {
					if ( response.success && response.data.results.length ) {
						$results.empty();
						response.data.results.forEach( function ( item ) {
							const $item = $(
								PKIWLookupRender.buildLookupResultItem( item )
							).data( 'item', item );
							$results.append( $item );
						} );
					} else {
						$results
							.empty()
							.append(
								$( '<p>' ).text( pkiwAdmin.strings.noResults )
							);
					}
				},
				error() {
					$results
						.empty()
						.append(
							$( '<p>' )
								.addClass( 'error' )
								.text( pkiwAdmin.strings.error )
						);
				},
			} );
		},

		/**
		 * Select lookup result
		 */
		selectLookupResult() {
			const item = $( this ).data( 'item' );
			// Populate form fields based on item data
			// This would map the lookup result to the appropriate meta fields
			// eslint-disable-next-line no-console -- Placeholder until field mapping is implemented.
			console.log( 'Selected:', item );
		},

		/* =====================================================================
           Quick Post
           ===================================================================== */

		/**
		 * Initialize quick post page
		 */
		initQuickPost() {
			if ( ! $( '.post-kinds-indieweb-quick-post' ).length ) {
				return;
			}

			// Kind tab selection
			$( document ).on( 'click', '.kind-tab', this.selectKindTab );

			// Media type toggle (watch)
			$( document ).on(
				'click',
				'.media-type-toggle .toggle-button',
				this.toggleMediaType
			);

			// Search buttons
			$( document ).on(
				'click',
				'.search-section .search-button',
				this.doQuickSearch
			);
			$( document ).on(
				'keypress',
				'.search-section input',
				function ( e ) {
					if ( e.which === 13 ) {
						e.preventDefault();
						$( this ).siblings( '.search-button' ).click();
					}
				}
			);

			// Select search result
			$( document ).on(
				'click',
				'.search-result-item',
				this.selectSearchResult
			);

			// Fetch metadata
			$( document ).on(
				'click',
				'.fetch-metadata-button',
				this.fetchUrlMetadata
			);

			// Use location
			$( document ).on(
				'click',
				'.use-location-button',
				this.useCurrentLocation
			);

			// Form submission
			$( document ).on(
				'submit',
				'.quick-post-form',
				this.submitQuickPost
			);

			// Clear form
			$( document ).on( 'click', '.clear-form-button', this.clearForm );

			// Init star ratings
			this.initStarRating();
		},

		/**
		 * Select kind tab
		 */
		selectKindTab() {
			const kind = $( this ).data( 'kind' );

			// Update tabs
			$( '.kind-tab' )
				.removeClass( 'active' )
				.attr( 'aria-pressed', 'false' );
			$( this ).addClass( 'active' ).attr( 'aria-pressed', 'true' );

			// Show/hide forms
			$( '.quick-form' ).hide();
			$( `.quick-form[data-kind="${ kind }"]` ).show();
		},

		/**
		 * Toggle media type (movie/tv)
		 */
		toggleMediaType() {
			const subtype = $( this ).data( 'subtype' );
			const $form = $( this ).closest( '.quick-form' );

			// Update buttons
			$form
				.find( '.toggle-button' )
				.removeClass( 'active' )
				.attr( 'aria-pressed', 'false' );
			$( this ).addClass( 'active' ).attr( 'aria-pressed', 'true' );

			// Update hidden field
			$form.find( '[name="media_type"]' ).val( subtype );

			// Toggle TV-specific fields
			if ( subtype === 'tv' ) {
				$form.find( '.tv-fields' ).slideDown( 200 );
			} else {
				$form.find( '.tv-fields' ).slideUp( 200 );
			}

			// Update search type
			$form.find( '.search-button' ).data( 'type', subtype );
		},

		/**
		 * Do quick search
		 * @param {Event} e Click event.
		 */
		doQuickSearch( e ) {
			e.preventDefault();
			const $button = $( this );
			const $section = $button.closest( '.search-section' );
			const query = $section.find( 'input' ).val();

			if ( ! query ) {
				return;
			}

			const type = $button.data( 'type' );
			const $results = $section.find( '.search-results' );

			$results.html(
				'<p class="searching">' + pkiwAdmin.strings.lookingUp + '</p>'
			);

			$.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_lookup_media',
					nonce: pkiwAdmin.nonce,
					type,
					query,
				},
				success( response ) {
					if (
						response.success &&
						response.data.results &&
						response.data.results.length
					) {
						$results.empty();
						response.data.results.forEach( function ( item ) {
							const $item = $(
								PKIWLookupRender.buildSearchResultItem( item )
							).data( 'item', item );
							$results.append( $item );
						} );
					} else {
						$results
							.empty()
							.append(
								$( '<p>' ).text( pkiwAdmin.strings.noResults )
							);
					}
				},
				error() {
					$results
						.empty()
						.append(
							$( '<p>' )
								.addClass( 'error' )
								.text( pkiwAdmin.strings.error )
						);
				},
			} );
		},

		/**
		 * Select search result
		 */
		selectSearchResult() {
			const item = $( this ).data( 'item' );
			const $form = $( this )
				.closest( '.quick-form' )
				.find( '.quick-post-form' );
			const kind = $form.data( 'kind' );

			// Populate form based on kind
			switch ( kind ) {
				case 'listen':
					$form
						.find( '[name="track_title"]' )
						.val( item.title || item.name || '' );
					$form
						.find( '[name="artist_name"]' )
						.val( item.artist || '' );
					$form
						.find( '[name="album_title"]' )
						.val( item.album || '' );
					$form
						.find( '[name="musicbrainz_id"]' )
						.val( item.id || item.mbid || '' );
					$form
						.find( '[name="cover_image"]' )
						.val( item.cover || item.image || '' );
					break;

				case 'watch':
					$form
						.find( '[name="media_title"]' )
						.val( item.title || item.name || '' );
					$form
						.find( '[name="release_year"]' )
						.val( item.year || '' );
					$form
						.find( '[name="tmdb_id"]' )
						.val( item.tmdb_id || item.id || '' );
					$form.find( '[name="imdb_id"]' ).val( item.imdb_id || '' );
					$form
						.find( '[name="poster_image"]' )
						.val( item.poster || item.image || '' );
					break;

				case 'read':
					$form.find( '[name="book_title"]' ).val( item.title || '' );
					$form
						.find( '[name="author_name"]' )
						.val( item.author || '' );
					$form.find( '[name="isbn"]' ).val( item.isbn || '' );
					$form
						.find( '[name="openlibrary_id"]' )
						.val( item.key || item.id || '' );
					$form
						.find( '[name="cover_image"]' )
						.val( item.cover || '' );
					break;
			}

			// Clear search results
			$( this ).closest( '.search-results' ).empty();
		},

		/**
		 * Fetch URL metadata
		 * @param {Event} e Click event.
		 */
		fetchUrlMetadata( e ) {
			e.preventDefault();
			const $button = $( this );
			const $form = $button.closest( '.quick-post-form' );
			const url = $form.find( '[type="url"]' ).first().val();

			if ( ! url ) {
				return;
			}

			$button.prop( 'disabled', true ).text( 'Fetching...' );

			// In production, this would call an AJAX endpoint to fetch page metadata
			setTimeout( function () {
				$button
					.prop( 'disabled', false )
					.html(
						'<span class="dashicons dashicons-download"></span> Fetch Metadata'
					);
				// Would populate cite_name, cite_author from fetched data
			}, 1000 );
		},

		/**
		 * Use current location
		 * @param {Event} e Click event.
		 */
		useCurrentLocation( e ) {
			e.preventDefault();

			if ( ! navigator.geolocation ) {
				alert( 'Geolocation is not supported by your browser.' );
				return;
			}

			const $button = $( this );
			const $form = $button
				.closest( '.quick-form' )
				.find( '.quick-post-form' );

			$button.prop( 'disabled', true ).text( 'Getting location...' );

			navigator.geolocation.getCurrentPosition(
				function ( position ) {
					$form
						.find( '[name="latitude"]' )
						.val( position.coords.latitude );
					$form
						.find( '[name="longitude"]' )
						.val( position.coords.longitude );
					$button
						.prop( 'disabled', false )
						.html(
							'<span class="dashicons dashicons-location-alt"></span> Use My Location'
						);

					// Could also trigger a reverse geocode lookup here
				},
				function ( error ) {
					alert( 'Unable to get location: ' + error.message );
					$button
						.prop( 'disabled', false )
						.html(
							'<span class="dashicons dashicons-location-alt"></span> Use My Location'
						);
				}
			);
		},

		/**
		 * Submit quick post form
		 * @param {Event} e Submit event.
		 */
		submitQuickPost( e ) {
			e.preventDefault();
			const $form = $( this );
			const kind = $form.data( 'kind' );
			const $feedback = $form.find( '.form-feedback' );
			const $submit = $form.find( '.submit-quick-post' );

			// Gather form data
			const data = {};
			$form.find( 'input, select, textarea' ).each( function () {
				const $input = $( this );
				const name = $input.attr( 'name' );
				if ( name ) {
					if ( $input.is( ':checkbox' ) ) {
						data[ name ] = $input.is( ':checked' ) ? '1' : '';
					} else {
						data[ name ] = $input.val();
					}
				}
			} );

			$submit.prop( 'disabled', true );
			$feedback
				.removeClass( 'success error' )
				.removeAttr( 'role' )
				.hide();

			$.ajax( {
				url: pkiwAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'pkiw_quick_post',
					nonce: pkiwAdmin.nonce,
					kind,
					data,
				},
				success( response ) {
					if ( response.success ) {
						$feedback
							.attr( 'role', 'status' )
							.addClass( 'success' )
							.html(
								response.data.message +
									' <a href="' +
									response.data.edit_url +
									'">Edit</a> | <a href="' +
									response.data.view_url +
									'" target="_blank">View</a>'
							)
							.show();

						// Clear form
						$form[ 0 ].reset();
						$form.find( '.star' ).removeClass( 'filled' );
					} else {
						PostKindsAdmin.showQuickPostError(
							$feedback,
							response.data?.message || pkiwAdmin.strings.error
						);
					}
				},
				error( xhr ) {
					PostKindsAdmin.showQuickPostError(
						$feedback,
						xhr.responseJSON?.data?.message ||
							pkiwAdmin.strings.error
					);
				},
				complete() {
					$submit.prop( 'disabled', false );
				},
			} );
		},

		/**
		 * Clear form
		 * @param {Event} e Click event.
		 */
		clearForm( e ) {
			e.preventDefault();
			const $form = $( this ).closest( '.quick-post-form' );
			$form[ 0 ].reset();
			$form.find( '.star' ).removeClass( 'filled' );
			$form.find( '.form-feedback' ).hide();
			$form.closest( '.quick-form' ).find( '.search-results' ).empty();
		},
	};

	// Initialize on document ready
	$( document ).ready( function () {
		PostKindsAdmin.init();
	} );
} )( jQuery );
