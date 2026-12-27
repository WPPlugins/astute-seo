(function() {
	var startBtn    = document.getElementById( 'astute-importer-start' );
	var progressDiv = document.getElementById( 'astute-importer-progress' );
	var progressBar = document.getElementById( 'astute-importer-bar' );
	var statusP     = document.getElementById( 'astute-importer-status' );
	var resultsDiv  = document.getElementById( 'astute-importer-results' );
	var nonce       = astseoImporter.nonce;
	var ajaxUrl     = astseoImporter.ajaxUrl;

	var totals = { migrated: 0, skipped: 0, empty: 0, error: 0 };
	var total  = 0;

	function getSource() {
		var radios = document.querySelectorAll( 'input[name="astute_importer_source"]' );
		for ( var i = 0; i < radios.length; i++ ) {
			if ( radios[i].checked ) return radios[i].value;
		}
		return '';
	}

	function getTypes() {
		var checks = document.querySelectorAll( 'input[name="astute_importer_types[]"]:checked' );
		var types  = [];
		for ( var i = 0; i < checks.length; i++ ) types.push( checks[i].value );
		return types;
	}

	function getOverwrite() {
		return document.getElementById( 'astute_importer_overwrite' ).checked ? '1' : '0';
	}

	function runBatch( offset ) {
		var types = getTypes();
		var body  = 'action=astute_seo_migrate'
			+ '&nonce=' + encodeURIComponent( nonce )
			+ '&source=' + encodeURIComponent( getSource() )
			+ '&overwrite=' + encodeURIComponent( getOverwrite() )
			+ '&offset=' + encodeURIComponent( offset );

		types.forEach( function( t ) {
			body += '&post_types[]=' + encodeURIComponent( t );
		} );

		var xhr = new XMLHttpRequest();
		xhr.open( 'POST', ajaxUrl, true );
		xhr.setRequestHeader( 'Content-Type', 'application/x-www-form-urlencoded' );
		xhr.onload = function() {
			var resp;
			try { resp = JSON.parse( xhr.responseText ); } catch (e) {
				statusP.textContent = 'Error: unexpected server response.';
				return;
			}
			if ( ! resp.success ) {
				statusP.textContent = 'Error: ' + ( resp.data && resp.data.message ? resp.data.message : 'Unknown error.' );
				return;
			}
			var data = resp.data;

			if ( ! total ) total = data.total;

			totals.migrated += data.counts.migrated;
			totals.skipped  += data.counts.skipped;
			totals.empty    += data.counts.empty;
			totals.error    += data.counts.error;

			var done = data.next_offset === -1;
			var pct  = total > 0 ? Math.min( 100, Math.round( ( done ? total : data.next_offset ) / total * 100 ) ) : 100;
			progressBar.style.width = pct + '%';
			statusP.textContent     = pct + '% — ' + totals.migrated + ' migrated, ' + totals.skipped + ' skipped, ' + totals.empty + ' empty...';

			if ( done ) {
				startBtn.disabled    = false;
				progressBar.style.width = '100%';
				statusP.textContent  = 'Done.';
				resultsDiv.style.display = '';
				resultsDiv.innerHTML = '<table class="widefat fixed striped" style="max-width:400px;margin-top:12px;">'
					+ '<thead><tr><th>Result</th><th>Count</th></tr></thead>'
					+ '<tbody>'
					+ '<tr><td>Migrated</td><td><strong>' + totals.migrated + '</strong></td></tr>'
					+ '<tr><td>Skipped (already had data)</td><td>' + totals.skipped + '</td></tr>'
					+ '<tr><td>Empty (no source data)</td><td>' + totals.empty + '</td></tr>'
					+ '<tr><td>Errors</td><td>' + totals.error + '</td></tr>'
					+ '</tbody></table>';
			} else {
				runBatch( data.next_offset );
			}
		};
		xhr.onerror = function() {
			statusP.textContent = 'Network error.';
			startBtn.disabled   = false;
		};
		xhr.send( body );
	}

	startBtn.addEventListener( 'click', function() {
		var source = getSource();
		if ( ! source ) {
			alert( 'Please select a source plugin.' );
			return;
		}
		if ( ! getTypes().length ) {
			alert( 'Please select at least one post type.' );
			return;
		}

		totals   = { migrated: 0, skipped: 0, empty: 0, error: 0 };
		total    = 0;

		startBtn.disabled         = true;
		progressDiv.style.display = '';
		resultsDiv.style.display  = 'none';
		progressBar.style.width   = '0%';
		statusP.textContent       = 'Starting...';

		runBatch( 0 );
	} );
}());
