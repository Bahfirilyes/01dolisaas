/* Refresh only when receipts or receiver status change; preserve active forms. */
(function () {
	const state = document.getElementById('tpe-poll');
	if (!state) return;
	async function poll() {
		try {
			const url = new URL(window.location.href);
			url.searchParams.set('action', 'displaypoll');
			const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store'});
			if (!response.ok) return;
			const next = await response.json();
			const editing = document.activeElement && /INPUT|BUTTON/.test(document.activeElement.tagName);
			if (!editing && (next.latest !== state.dataset.latest || String(Number(next.running)) !== state.dataset.running || String(Number(next.restart)) !== state.dataset.restart)) window.location.reload();
		} catch (error) { /* Keep the current ticket visible while disconnected. */ }
		finally { setTimeout(poll, 2000); }
	}
	setTimeout(poll, 2000);
})();
