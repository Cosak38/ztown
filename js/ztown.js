/* Copyright (C) 2026 Dippo (https://dippo.fr) - Licence GNU GPL v3 <https://gnu.org>
 * zTown : auto-complétion en temps réel de la ville depuis le code postal (mono et multi-villes via datalist). */
(function () {
	'use strict';

	var ZIP_RX  = /(zip|code_?postal|postcode)$/i;
	var TOWN_RX = /(town|ville|city)$/i;
	var timers = new WeakMap();

	function findTownInput(zipInput) {
		var form = zipInput.closest('form') || document;
		var inputs = Array.from(form.querySelectorAll('input[type="text"], input:not([type])'));
		var idx = inputs.indexOf(zipInput);
		// Cherche d'abord le champ ville qui suit immédiatement le champ code postal
		for (var i = Math.max(0, idx + 1); i < inputs.length; i++) {
			if (TOWN_RX.test(inputs[i].name || '') || TOWN_RX.test(inputs[i].id || '')) return inputs[i];
		}
		// Sinon cherche dans tout le formulaire
		for (var j = 0; j < inputs.length; j++) {
			if (inputs[j] !== zipInput && (TOWN_RX.test(inputs[j].name || '') || TOWN_RX.test(inputs[j].id || ''))) return inputs[j];
		}
		return null;
	}

	function onZipInput(e) {
		var zipInput = e.target;
		var zip = (zipInput.value || '').trim();
		var townInput = findTownInput(zipInput);
		if (!townInput || zip.length < (window.ztownMinChars || 2)) return;

		clearTimeout(timers.get(zipInput));
		timers.set(zipInput, setTimeout(function () {
			var form = zipInput.closest('form') || document;
			var paysSelect = form.querySelector('select[name="country_id"], select[name="fk_pays"], select[name="country"]')
				|| document.querySelector('select[name="country_id"], select[name="fk_pays"], select[name="country"]');
			var pays = paysSelect ? (paysSelect.value || 0) : 0;

			fetch(window.ztownAjaxUrl + '?zip=' + encodeURIComponent(zip) + '&pays=' + encodeURIComponent(pays), {
				headers: { 'X-Requested-With': 'XMLHttpRequest' }
			})
				.then(function (r) { return r.json(); })
				.then(function (list) {
					if (!list || !list.length) return;
					var dlId = 'ztown-dl-' + (townInput.id || townInput.name || 'x');
					var old = document.getElementById(dlId);
					if (old) old.remove();

					if (list.length === 1 && list[0].zip.toLowerCase() === zip.toLowerCase()) {
						townInput.removeAttribute('list');
						townInput.value = list[0].town;
						townInput.dispatchEvent(new Event('change', { bubbles: true }));
					} else {
						var dl = document.createElement('datalist');
						dl.id = dlId;
						list.forEach(function (o) {
							var opt = document.createElement('option');
							opt.value = o.town;
							opt.label = o.zip + ' - ' + o.town;
							dl.appendChild(opt);
						});
						townInput.setAttribute('list', dlId);
						townInput.parentNode.insertBefore(dl, townInput.nextSibling);
						if (e.type === 'change' && list.length > 0 && !townInput.value) {
							townInput.value = list[0].town;
						}
					}
				})
				.catch(function () {});
		}, 250));
	}

	['input', 'change'].forEach(function (evt) {
		document.addEventListener(evt, function (e) {
			var el = e.target;
			if (el && el.tagName === 'INPUT' && (ZIP_RX.test(el.id || '') || ZIP_RX.test(el.name || ''))) onZipInput(e);
		});
	});
})();
