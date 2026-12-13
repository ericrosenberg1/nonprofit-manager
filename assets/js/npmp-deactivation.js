/**
 * Nonprofit Manager: optional deactivation reasons on the Plugins screen.
 *
 * We open the dialog from includes/npmp-deactivation-form.php when the owner
 * clicks our Deactivate link. On Skip we send nothing. On Send we post the
 * answer as a form body (no CORS preflight) with navigator.sendBeacon, or
 * fetch with keepalive and a 2-second cap, and we go on to the Deactivate
 * link either way. With no <dialog> support we leave the link alone.
 */
(function () {
	'use strict';

	var cfg = window.npmpDeactivation;
	var dialog = document.getElementById('npmp-deactivation');
	if (!cfg || !dialog || typeof dialog.showModal !== 'function') {
		return;
	}

	var row = document.querySelector('tr[data-plugin="' + cfg.plugin + '"]');
	var link = row ? row.querySelector('.deactivate a') : null;
	if (!link) {
		return;
	}

	var sendBtn = dialog.querySelector('[data-npmp-deactivation="send"]');
	var skipBtn = dialog.querySelector('[data-npmp-deactivation="skip"]');
	var cancelBtn = dialog.querySelector('[data-npmp-deactivation="cancel"]');
	var radios = dialog.querySelectorAll('input[name="npmp_deactivation_reason"]');
	var leaving = false;

	function picked() {
		for (var i = 0; i < radios.length; i++) {
			if (radios[i].checked) {
				return radios[i];
			}
		}
		return null;
	}

	function showDetails() {
		var choice = picked();
		var boxes = dialog.querySelectorAll('.npmp-deactivation__details');
		for (var i = 0; i < boxes.length; i++) {
			boxes[i].hidden = !(choice && choice.closest('.npmp-deactivation__reason').contains(boxes[i]));
		}
		sendBtn.disabled = !choice;
	}

	function go() {
		if (leaving) {
			return;
		}
		leaving = true;
		window.location.href = link.href;
	}

	function send() {
		var choice = picked();
		if (!choice) {
			return;
		}
		var wrap = choice.closest('.npmp-deactivation__reason');
		var box = wrap.querySelector('textarea');
		var body = new URLSearchParams();
		body.append('reason', choice.value);
		body.append('details', box ? box.value.slice(0, cfg.maxChars) : '');
		Object.keys(cfg.payload).forEach(function (key) {
			body.append(key, cfg.payload[key]);
		});
		sendBtn.disabled = true;
		skipBtn.disabled = true;
		try {
			if (navigator.sendBeacon && navigator.sendBeacon(cfg.url, body)) {
				go();
				return;
			}
		} catch (e) {
			// Fall through to fetch.
		}
		window.setTimeout(go, 2000);
		try {
			window.fetch(cfg.url, { method: 'POST', body: body, mode: 'no-cors', keepalive: true, credentials: 'omit' }).then(go, go);
		} catch (e) {
			go();
		}
	}

	function trapTab(e) {
		if (e.key !== 'Tab') {
			return;
		}
		var items = Array.prototype.filter.call(
			dialog.querySelectorAll('input, textarea, button, a[href]'),
			function (el) {
				return !el.disabled && el.offsetParent !== null;
			}
		);
		if (!items.length) {
			return;
		}
		var first = items[0];
		var last = items[items.length - 1];
		if (e.shiftKey && document.activeElement === first) {
			e.preventDefault();
			last.focus();
		} else if (!e.shiftKey && document.activeElement === last) {
			e.preventDefault();
			first.focus();
		}
	}

	link.addEventListener('click', function (e) {
		if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) {
			return;
		}
		e.preventDefault();
		leaving = false;
		sendBtn.disabled = !picked();
		skipBtn.disabled = false;
		dialog.showModal();
		(picked() || radios[0]).focus();
	});

	for (var i = 0; i < radios.length; i++) {
		radios[i].addEventListener('change', showDetails);
	}
	sendBtn.addEventListener('click', send);
	skipBtn.addEventListener('click', go);
	cancelBtn.addEventListener('click', function () {
		dialog.close();
	});
	dialog.addEventListener('keydown', trapTab);
	// We let Esc close the dialog, and on close we put focus back on the link.
	dialog.addEventListener('close', function () {
		if (!leaving) {
			link.focus();
		}
	});
	// We close the dialog on a click outside the form.
	dialog.addEventListener('click', function (e) {
		if (e.target === dialog) {
			dialog.close();
		}
	});
})();
