/* Smart Affiliate Links – admin scripts */
(function () {
	'use strict';

	function copyText(text, button) {
		var done = function () {
			var old = button.textContent;
			button.textContent = SAL.copied;
			setTimeout(function () { button.textContent = old; }, 1500);
		};
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(done);
			return;
		}
		var area = document.createElement('textarea');
		area.value = text;
		area.style.position = 'fixed';
		area.style.opacity = '0';
		document.body.appendChild(area);
		area.select();
		try { document.execCommand('copy'); done(); } catch (e) {}
		document.body.removeChild(area);
	}

	function checkLink(id) {
		var target = document.getElementById('sal-health-' + id);
		if (target) { target.textContent = SAL.checking; }
		var body = new URLSearchParams();
		body.append('action', 'sal_check_link');
		body.append('nonce', SAL.nonce);
		body.append('link_id', id);
		return fetch(SAL.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (target) {
					target.innerHTML = res && res.success ? res.data.badge : '<span class="sal-badge sal-badge--bad">' + SAL.failed + '</span>';
				}
			})
			.catch(function () {
				if (target) { target.innerHTML = '<span class="sal-badge sal-badge--bad">' + SAL.failed + '</span>'; }
			});
	}

	document.addEventListener('click', function (e) {
		var copy = e.target.closest('.sal-copy');
		if (copy) {
			e.preventDefault();
			copyText(copy.getAttribute('data-copy'), copy);
			return;
		}
		var check = e.target.closest('.sal-check');
		if (check) {
			e.preventDefault();
			checkLink(check.getAttribute('data-id'));
		}
	});

	var all = document.getElementById('sal-check-all');
	if (all) {
		all.addEventListener('click', function () {
			var ids = [];
			try { ids = JSON.parse(all.getAttribute('data-ids')) || []; } catch (e) {}
			var progress = document.getElementById('sal-check-all-progress');
			var table = document.getElementById('sal-check-results');
			if (table) { table.style.display = ''; }
			all.disabled = true;
			var i = 0;
			var next = function () {
				if (i >= ids.length) {
					progress.textContent = SAL.done;
					all.disabled = false;
					return;
				}
				progress.textContent = (i + 1) + ' / ' + ids.length;
				checkLink(ids[i]).then(function () { i++; next(); });
			};
			next();
		});
	}
})();
