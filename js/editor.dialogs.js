// Property dialog management for the map editor; loaded after editor.js.

/**
 * Open an editor dialog as a non-modal jQuery UI dialog. Closing the
 * configuration editor reopens the properties dialog it was launched from.
 *
 * @param {string} dlg Element id of the dialog.
 * @returns {void}
 */
function show_dialog(dlg) {
	mapmode('existing');
	wmResetActionHelp();
	if (dlg == 'dlgMapProperties') {
		if ($('#map_bgfile.dd-container').length) {
			$('#map_bgfile').ddslick('destroy');
		}

		// Use ddSlick's data API because its option parser calls $.trim on jQuery 4.
		var background = $('#map_bgfile');
		var selected = background.val();
		var options = background.find('option');
		var items = options.map(function() {
			var option = $(this);
			return {
				text: option.text().trim(),
				value: option.val(),
				selected: option.is(':selected'),
				description: option.data('description'),
				imageSrc: option.data('imagesrc')
			};
		}).get();

		options.detach();
		try {
			background.ddslick({height: 240, data: items});
		} finally {
			// ddSlick retains this select for value changes and dialog reopens.
			background.append(options).val(selected);
		}

		$('.dd-container').on('click', function() {
			$('.ui-dialog').css('z-index', '100');
			$('.dd-options, .dd-container').css('z-index', '500');
		});
	}

	$('#'+dlg).dialog({
		autoOpen: true,
		width: dlg === 'dlgImages' ? Math.min(900, $(window).width() - 40) : 600,
		height: 'auto',
		modal: false,
		resizable: false,
		draggable: true,
		close: function() {
			$('#action').val('');
			mapmode('existing');
			if (dlg === 'dlgTextEdit') {
				var parent = $(this).data('wm-config-parent');
				$(this).removeData('wm-config-parent');
				if (parent) {
					show_dialog(parent);
					$('#action').val(parent === 'dlgLinkProperties' ? 'set_link_properties' : 'set_node_properties');
					$(parent === 'dlgLinkProperties' ? '#link_edit' : '#node_edit').attr('tabindex', '-1').trigger('focus');
				}
			}
		},
		open: function() {
			$(this).closest('.ui-dialog').addClass('wm-editor-dialog');
			$(this).find('.ui-autocomplete-input').each(function() {
				$(this).autocomplete('option', 'appendTo', $(this).closest('.ui-dialog'));
			});
			$('select').not('#node_iconfilename, #map_bgfile').not('.select2-hidden-accessible').selectmenu({
				open: function() {
					$('.ui-dialog').css('z-index', '20');
				}
			});
		}
	});
}

/**
 * Close an editor dialog if it has been opened and clear the pending action.
 *
 * @param {string} dlg Element id of the dialog.
 * @returns {void}
 */
function hide_dialog(dlg) {
	if ($('#'+dlg).dialog('instance')) {
		$('#'+dlg).dialog('close');
	}

	$('#action').val('');
}

/**
 * Close every editor dialog without restoring a configuration editor's parent.
 *
 * @returns {void}
 */
function hide_all_dialogs() {
	// Navigation to another task must not reopen the configuration editor's parent.
	$('#dlgTextEdit').removeData('wm-config-parent');
	hide_dialog('dlgMapProperties');
	hide_dialog('dlgMapStyle');
	hide_dialog('dlgLinkProperties');
	hide_dialog('dlgTextEdit');
	hide_dialog('dlgNodeProperties');
	hide_dialog('dlgNoteProperties');
	hide_dialog('dlgColours');
	hide_dialog('dlgImages');
	hide_dialog('dlgEditorSettings');
}

if (typeof module !== 'undefined' && module.exports) {
	module.exports = {show_dialog: show_dialog, hide_dialog: hide_dialog, hide_all_dialogs: hide_all_dialogs};
}
