/**
 * Alt Wizard For WordPress — Admin JS
 *
 * Responsibilities:
 *  - Single save (AJAX) with per-row status feedback
 *  - Single revert (pure-JS, no AJAX) — restores last known-good value
 *  - Dirty-state tracking (highlights unsaved edits)
 *  - Bulk save (one batched AJAX call)
 *  - Bulk revert (pure-JS)
 *  - Select-all checkbox
 *  - Enable/disable bulk buttons based on selection
 */
( function ( $ ) {
	'use strict';

	const { ajaxUrl, nonce, i18n } = window.AltWizard;

	// -----------------------------------------------------------------------
	// DOM refs
	// -----------------------------------------------------------------------
	const $table     = $( '.aw-table' );
	const $selectAll = $( '#aw-select-all' );
	const $bulkSave  = $( '#aw-bulk-save' );
	const $bulkRevert= $( '#aw-bulk-revert' );
	const $bulkStatus= $( '#aw-bulk-status' );

	// -----------------------------------------------------------------------
	// Helper: set row status
	// -----------------------------------------------------------------------
	function setRowStatus( $row, state, message ) {
		const $status = $row.find( '.aw-row-status' );
		$status
			.removeClass( 'is-saving is-saved is-error is-reverted' )
			.addClass( 'is-' + state )
			.text( message );
	}

	// -----------------------------------------------------------------------
	// Helper: set bulk status
	// -----------------------------------------------------------------------
	function setBulkStatus( state, message ) {
		$bulkStatus
			.removeClass( 'is-saving is-saved is-error is-reverted' )
			.addClass( 'is-' + state )
			.text( message );
	}

	// -----------------------------------------------------------------------
	// Helper: clear a row's status after a delay
	// -----------------------------------------------------------------------
	function clearRowStatusLater( $row, delay ) {
		delay = delay || 3000;
		setTimeout( function () {
			$row.find( '.aw-row-status' )
				.removeClass( 'is-saving is-saved is-error is-reverted' )
				.text( '' );
		}, delay );
	}

	// -----------------------------------------------------------------------
	// Dirty tracking — mark rows with unsaved changes
	// -----------------------------------------------------------------------
	$table.on( 'input', '.aw-alt-input', function () {
		const $input = $( this );
		const $row   = $input.closest( '.aw-row' );
		const isDirty = $input.val() !== $input.data( 'original' );
		$row.toggleClass( 'is-dirty', isDirty );
	} );

	// -----------------------------------------------------------------------
	// Single Save
	// -----------------------------------------------------------------------
	$table.on( 'click', '.aw-save-btn', function () {
		const $btn    = $( this );
		const $row    = $btn.closest( '.aw-row' );
		const id      = parseInt( $row.data( 'id' ), 10 );
		const $input  = $row.find( '.aw-alt-input' );
		const altText = $input.val();

		$btn.prop( 'disabled', true );
		setRowStatus( $row, 'saving', i18n.saving );

		$.post( ajaxUrl, {
			action:        'alt_wizard_save_single',
			nonce:         nonce,
			attachment_id: id,
			alt_text:      altText,
		} )
		.done( function ( response ) {
			if ( response.success ) {
				// Update the "original" so revert goes back to this value
				$input.data( 'original', response.data.alt_text );
				$row.removeClass( 'is-dirty has-save-error' );
				updateBadge( $row, response.data.alt_text );
				setRowStatus( $row, 'saved', i18n.saved );
				clearRowStatusLater( $row );
			} else {
				$row.addClass( 'has-save-error' );
				setRowStatus( $row, 'error', response.data.message || i18n.saveError );
			}
		} )
		.fail( function () {
			$row.addClass( 'has-save-error' );
			setRowStatus( $row, 'error', i18n.saveError );
		} )
		.always( function () {
			$btn.prop( 'disabled', false );
		} );
	} );

	// -----------------------------------------------------------------------
	// Single Revert — pure JS, no AJAX
	// -----------------------------------------------------------------------
	$table.on( 'click', '.aw-revert-btn', function () {
		const $row   = $( this ).closest( '.aw-row' );
		const $input = $row.find( '.aw-alt-input' );
		$input.val( $input.data( 'original' ) );
		$row.removeClass( 'is-dirty has-save-error' );
		setRowStatus( $row, 'reverted', i18n.reverted );
		clearRowStatusLater( $row, 2000 );
	} );

	// -----------------------------------------------------------------------
	// Select-all checkbox
	// -----------------------------------------------------------------------
	$selectAll.on( 'change', function () {
		$table.find( '.aw-row-check' ).prop( 'checked', this.checked );
		updateBulkButtons();
	} );

	$table.on( 'change', '.aw-row-check', function () {
		// Uncheck select-all if any row is unchecked
		if ( ! this.checked ) {
			$selectAll.prop( 'checked', false );
		} else {
			// Check select-all if every row is now checked
			const total   = $table.find( '.aw-row-check' ).length;
			const checked = $table.find( '.aw-row-check:checked' ).length;
			$selectAll.prop( 'checked', total === checked );
		}
		updateBulkButtons();
	} );

	function updateBulkButtons() {
		const hasSelection = $table.find( '.aw-row-check:checked' ).length > 0;
		$bulkSave.prop( 'disabled', ! hasSelection );
		$bulkRevert.prop( 'disabled', ! hasSelection );
	}

	// -----------------------------------------------------------------------
	// Bulk Save
	// -----------------------------------------------------------------------
	$bulkSave.on( 'click', function () {
		const $checked = $table.find( '.aw-row-check:checked' );
		if ( ! $checked.length ) {
			setBulkStatus( 'error', i18n.noSelection );
			return;
		}

		const items = [];
		$checked.each( function () {
			const $row = $( this ).closest( '.aw-row' );
			items.push( {
				attachment_id: $row.data( 'id' ),
				alt_text:      $row.find( '.aw-alt-input' ).val(),
			} );
		} );

		$bulkSave.prop( 'disabled', true );
		$bulkRevert.prop( 'disabled', true );
		setBulkStatus( 'saving', i18n.bulkSaving );

		$.post( ajaxUrl, {
			action: 'alt_wizard_save_bulk',
			nonce:  nonce,
			items:  items,
		} )
		.done( function ( response ) {
			// Both success (200) and partial failure (207 — jQuery treats it as done)
			const results = response.success
				? response.data.results
				: ( response.data && response.data.results ? response.data.results : [] );

			let anyError = false;

			results.forEach( function ( result ) {
				const $row   = $table.find( '.aw-row[data-id="' + result.attachment_id + '"]' );
				const $input = $row.find( '.aw-alt-input' );

				if ( result.success ) {
					$input.data( 'original', result.alt_text );
					$row.removeClass( 'is-dirty has-save-error' );
					updateBadge( $row, result.alt_text );
					setRowStatus( $row, 'saved', i18n.saved );
					clearRowStatusLater( $row );
				} else {
					anyError = true;
					$row.addClass( 'has-save-error' );
					setRowStatus( $row, 'error', result.message || i18n.saveError );
				}
			} );

			if ( anyError ) {
				setBulkStatus( 'error', i18n.bulkError );
			} else {
				setBulkStatus( 'saved', i18n.bulkSaved );
				setTimeout( function () { $bulkStatus.text( '' ).removeClass( 'is-saved' ); }, 3000 );
			}
		} )
		.fail( function () {
			setBulkStatus( 'error', i18n.bulkError );
		} )
		.always( function () {
			updateBulkButtons();
		} );
	} );

	// -----------------------------------------------------------------------
	// Bulk Revert — pure JS, no AJAX
	// -----------------------------------------------------------------------
	$bulkRevert.on( 'click', function () {
		const $checked = $table.find( '.aw-row-check:checked' );
		if ( ! $checked.length ) {
			setBulkStatus( 'error', i18n.noSelection );
			return;
		}

		$checked.each( function () {
			const $row   = $( this ).closest( '.aw-row' );
			const $input = $row.find( '.aw-alt-input' );
			$input.val( $input.data( 'original' ) );
			$row.removeClass( 'is-dirty has-save-error' );
			setRowStatus( $row, 'reverted', i18n.reverted );
			clearRowStatusLater( $row, 2000 );
		} );

		setBulkStatus( 'reverted', i18n.bulkReverted );
		setTimeout( function () { $bulkStatus.text( '' ).removeClass( 'is-reverted' ); }, 2500 );
	} );

	// -----------------------------------------------------------------------
	// Badge updater — keeps Has alt / Missing alt badge in sync after saves
	// -----------------------------------------------------------------------
	function updateBadge( $row, altText ) {
		const $badge = $row.find( '.aw-badge' );
		if ( altText && altText.trim() !== '' ) {
			$badge
				.removeClass( 'aw-badge--missing' )
				.addClass( 'aw-badge--ok' )
				.text( 'Has alt' );
		} else {
			$badge
				.removeClass( 'aw-badge--ok' )
				.addClass( 'aw-badge--missing' )
				.text( 'Missing alt' );
		}
	}

	// -----------------------------------------------------------------------
	// Init — disable bulk buttons on load (nothing selected yet)
	// -----------------------------------------------------------------------
	updateBulkButtons();

} )( jQuery );
