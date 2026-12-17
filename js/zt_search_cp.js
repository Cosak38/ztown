/* Copyright (C) 2026 DIPPO <contact@dippo.fr> - Licence GNU GPL v3
 * zTown : auto-complétion code postal -> ville filtrée par pays avec mise en forme CEDEX. */
(function () {
	'use strict';

	function resolveAjaxUrl() {
		if (window.ztownAjaxUrl) return window.ztownAjaxUrl;
		var sc = document.querySelector('script[src*="/ztown/js/zt_search_cp"]');
		return sc ? sc.src.replace(/\/js\/.*$/, '/admin/ztownajax.php') : '/custom/ztown/admin/ztownajax.php';
	}

	function formatZipAndTown(rawZip, rawTown) {
		var zipStr = String(rawZip || '').trim();
		var townStr = String(rawTown || '').replace(/\s*\([^)]*\)\s*$/, '').trim();

		var m = zipStr.match(/\bCED(?:EX)?\s*([0-9][0-9A-Z]{0,3})\s*$/i);
		var cedexSuffix = m ? ('CEDEX' + (m[1] ? ' ' + m[1].toUpperCase().trim() : '')) : '';
		var pureZip = zipStr.replace(/\s*CED.*$/i, '').trim();

		townStr = townStr.replace(/\bCEDE\s*$/i, 'CEDEX');
		if (cedexSuffix !== '') {
			townStr = townStr.replace(/\s*\bCEDEX(?:\s*[0-9A-Z]+)?\s*$/i, '').trim() + ' ' + cedexSuffix;
		}
		townStr = townStr.replace(/\s{2,}/g, ' ').trim();

		return { zip: pureZip, town: townStr };
	}

	function unlockZipFields() {
		document.querySelectorAll('input[name*="zip"], input[id*="zip"]').forEach(function (el) {
			el.removeAttribute('maxlength');
			el.setAttribute('autocomplete', 'new-password');
		});
	}

	function hookDolibarrAutocomplete() {
		unlockZipFields();
		if (!window.jQuery || !jQuery.fn || !jQuery.fn.autocomplete) return;
		var ajaxUrl = resolveAjaxUrl();

		jQuery('input[name*="zip"], input[id*="zip"]').each(function () {
			var $zip = jQuery(this);
			var $form = $zip.closest('form');
			var $town = $form.find('input[name*="town"], input[id*="town"]').first();
			if (!$town.length) return;
			$town.attr('autocomplete', 'new-password');

			var fetchZtown = function (request, response) {
				var pays = $form.find('select[name="country_id"], select[name="fk_pays"], #selectcountry_id').val()
					|| jQuery('select[name="country_id"], select[name="fk_pays"], #selectcountry_id').first().val() || 0;
				jQuery.getJSON(ajaxUrl, { zip: request.term, pays: pays })
					.done(function (list) {
						if (!jQuery.isArray(list)) { response([]); return; }
						response(jQuery.map(list, function (item) {
							var res = formatZipAndTown(item.zip, item.town);
							if (!res.zip && !res.town) return null;
							return { label: res.zip + ' — ' + res.town, value: res.zip, town: res.town };
						}));
					})
					.fail(function (jq, st) {
						try { console.warn('zTown : échec AJAX (' + st + ') sur ' + ajaxUrl); } catch (e) {}
						response([]);
					});
			};

			var onSelectZtown = function (event, ui) {
				var res = formatZipAndTown(ui.item.value, ui.item.town);
				$zip.val(res.zip).trigger('change');
				$town.val(res.town).trigger('change');
				return false;
			};

			if (!$zip.data('ztBlur')) {
				$zip.data('ztBlur', true);
				$zip.on('blur', function () {
					if (/\bCED/i.test($zip.val())) {
						var res = formatZipAndTown($zip.val(), $town.val());
						$zip.val(res.zip);
						if (res.town) $town.val(res.town).trigger('change');
					}
				});
			}

			$zip.attr('autocomplete', 'new-password').removeAttr('maxlength');
			// Réapplication systématique : couvre le cas où l'autocomplete natif Dolibarr
			// (core/ajax/ziptown.php) s'initialise après nous et écraserait la source
			if ($zip.data('ui-autocomplete')) {
				$zip.autocomplete('option', 'source', fetchZtown);
				$zip.autocomplete('option', 'select', onSelectZtown);
				$zip.autocomplete('option', 'minLength', window.ztownMinChars || 2);
			} else {
				$zip.autocomplete({ minLength: window.ztownMinChars || 2, source: fetchZtown, select: onSelectZtown });
			}
			$zip.data('ztHooked', true);
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', hookDolibarrAutocomplete);
	} else {
		hookDolibarrAutocomplete();
	}
	window.addEventListener('load', function () {
		hookDolibarrAutocomplete();
		setTimeout(hookDolibarrAutocomplete, 400);
	});
	document.addEventListener('focusin', function (e) {
		if (e.target && e.target.tagName === 'INPUT' && (/zip/i.test(e.target.name || '') || /zip/i.test(e.target.id || ''))) {
			e.target.removeAttribute('maxlength');
			hookDolibarrAutocomplete();
		}
	});
})();
