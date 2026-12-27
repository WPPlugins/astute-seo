(function () {
	var nonce  = astseoRedirects.nonce;
	var delNonce = astseoRedirects.deleteNonce;

	window.astuteViewLog = function (redirectId, slug) {
		var overlay = document.getElementById('astute-log-overlay');
		overlay.style.display = 'flex';
		document.getElementById('astute-log-slug').textContent = slug;
		document.getElementById('astute-log-body').innerHTML = '<p>' + astseoRedirects.loading + '</p>';

		var fd = new FormData();
		fd.append('action', 'astute_redirect_visit_log');
		fd.append('redirect_id', redirectId);
		fd.append('nonce', nonce);

		fetch(ajaxurl, { method: 'POST', body: fd })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				document.getElementById('astute-log-body').innerHTML =
					json.success ? json.data.html : '<p style="color:red;">' + astseoRedirects.errorLog + '</p>';
			})
			.catch(function () {
				document.getElementById('astute-log-body').innerHTML = '<p style="color:red;">' + astseoRedirects.networkError + '</p>';
			});
	};

	window.astuteCloseLog = function () {
		document.getElementById('astute-log-overlay').style.display = 'none';
	};

	window.astuteDeleteRedirect = function (id) {
		if (!confirm(astseoRedirects.confirmDelete)) return;
		var form = document.createElement('form');
		form.method = 'POST';
		form.action = '';
		[['delete_redirect_nonce', delNonce], ['redirect_id', id]].forEach(function (p) {
			var i = document.createElement('input');
			i.type = 'hidden'; i.name = p[0]; i.value = p[1];
			form.appendChild(i);
		});
		document.body.appendChild(form);
		form.submit();
	};
}());
