(function () {
	'use strict';

	try {
		var params = new URLSearchParams(window.location.search);
		var oppref = params.get('oppref');
		if (!oppref || !/^[a-zA-Z0-9_.-]{1,255}$/.test(oppref)) {
			return;
		}

		var maxAge = 30 * 24 * 60 * 60; // 30 days
		var secure = window.location.protocol === 'https:' ? '; Secure' : '';
		document.cookie = '__oppref=' + encodeURIComponent(oppref) + '; Path=/; Max-Age=' + maxAge + '; SameSite=Lax' + secure;
	} catch (e) {}
})();
