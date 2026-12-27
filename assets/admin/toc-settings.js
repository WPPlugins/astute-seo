(function () {
	var toggle = document.getElementById('astute-toc-collapsible-toggle');
	var row    = document.getElementById('astute-toc-collapsed-row');
	if (!toggle || !row) return;
	toggle.addEventListener('change', function () {
		row.style.display = this.checked ? '' : 'none';
	});
}());
