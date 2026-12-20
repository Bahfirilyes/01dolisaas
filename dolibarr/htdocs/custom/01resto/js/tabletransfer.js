/* SPDX-License-Identifier: GPL-3.0-or-later */
(function () {
    'use strict';
    const config = window.restoTableTransfer;
    if (!config || !/\/takepos\/floors\.php$/.test(window.location.pathname)) return;
    if (new URLSearchParams(window.location.search).get('mode') === 'edit') return;

    function mount() {
        const messages = config.messages;
        const storageKey = '01resto-map-transfer:' + config.url + ':' + config.terminal;
        let selected = null, moving = false, busy = false, loading = false, sequence = 0, errorMessage = '';
        // Resume only actual floor navigation, never a newly opened table-map popup.
        try {
            const previous = new URL(document.referrer || window.location.href);
            if (document.referrer && /\/takepos\/floors\.php$/.test(previous.pathname)) {
                const saved = JSON.parse(window.sessionStorage.getItem(storageKey) || 'null');
                if (saved && Number.isInteger(saved.source) && saved.source > 0 && Number.isInteger(saved.invoiceid) && saved.invoiceid > 0) {
                    selected = saved; moving = true;
                }
            } else window.sessionStorage.removeItem(storageKey);
        } catch (error) { /* Optional persistence between floors. */ }

        const panel = document.createElement('section');
        panel.id = 'resto-transfer-toolbar';
        panel.setAttribute('aria-live', 'polite');
        panel.style.cssText = 'position:fixed;right:16px;top:16px;z-index:10000;box-sizing:border-box;background:#fff;border:1px solid #ddd;border-radius:10px;padding:16px;width:380px;max-width:calc(100% - 32px);box-shadow:0 4px 16px #0002;display:none!important';
        const heading = document.createElement('strong');
        heading.style.cssText = 'display:block;padding-right:26px;font-size:1.05em';
        const status = document.createElement('p');
        status.setAttribute('role', 'status');
        status.style.cssText = 'margin:8px 0 12px;line-height:1.4';
        const actions = document.createElement('div');
        actions.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px';
        function button(label) {
            const element = document.createElement('button');
            element.type = 'button'; element.className = 'button'; element.textContent = label;
            element.style.setProperty('margin', '0', 'important');
            return element;
        }
        const open = button(messages.RestoMoveOpenOrder);
        const move = button(messages.RestoMoveThisOrder);
        const cancel = button(messages.Cancel);
        const close = button('×');
        close.setAttribute('aria-label', messages.RestoMoveClose);
        close.style.cssText = 'position:absolute;right:8px;top:6px;border:0;background:transparent;font-size:24px;padding:0 6px;cursor:pointer';
        actions.append(open, move, cancel);
        panel.append(heading, status, actions, close);
        document.body.append(panel);
        function show(element, visible, display = 'inline-block') {
            // Dolibarr's .button CSS can override the browser's [hidden] rule.
            element.hidden = !visible;
            element.style.setProperty('display', visible ? display : 'none', 'important');
        }
        function persist() {
            try {
                if (moving && selected && selected.invoiceid) window.sessionStorage.setItem(storageKey, JSON.stringify(selected));
                else window.sessionStorage.removeItem(storageKey);
            } catch (error) { /* Selection still works when storage is unavailable. */ }
        }
        function decorate() {
            document.querySelectorAll('.tablediv').forEach(function (table) {
                const current = selected && Number(table.id.replace('tablename', '')) === selected.source;
                table.style.outline = current ? '3px solid #2563eb' : (moving && !table.classList.contains('red') ? '3px dashed #00a884' : '');
                table.style.outlineOffset = selected ? '3px' : '';
                table.style.opacity = moving && table.classList.contains('red') && !current ? '0.55' : '';
                table.style.cursor = moving ? (current || table.classList.contains('red') || busy ? 'not-allowed' : 'pointer') : '';
            });
        }
        function update() {
            show(panel, !!selected || !!errorMessage || busy, 'block');
            heading.textContent = selected ? messages.RestoMoveSelectedTable + ' ' + selected.label : '';
            status.textContent = errorMessage || (busy ? messages.RestoMovingOrder : (loading ? messages.RestoMoveLoading : (moving ? messages.RestoMovePickOnMap : messages.RestoMoveSelectedHelp)));
            status.style.color = errorMessage ? '#b91c1c' : '';
            show(open, !!selected && !moving && !loading && !busy);
            show(move, !!selected && !!selected.invoiceid && !moving && !loading && !busy);
            show(cancel, moving && !busy);
            show(close, (!!selected || !!errorMessage) && !moving && !busy);
            open.disabled = busy; move.disabled = busy; cancel.disabled = busy;
            persist(); decorate();
        }
        function clear() {
            sequence++; selected = null; moving = false; loading = false; errorMessage = ''; update();
        }
        async function responseJson(response) {
            let result;
            try { result = await response.json(); }
            catch (error) { throw new Error(messages.RestoTransferFailed); }
            return result;
        }
        async function select(table, id) {
            const current = ++sequence;
            selected = {source: id, invoiceid: 0, label: table.textContent.trim() || String(id)};
            moving = false; loading = true; errorMessage = ''; update();
            try {
                const query = new URLSearchParams({ajax: '1', action: 'sourceInfo', source: String(id), token: config.token});
                const response = await fetch(config.url + '?' + query.toString(), {credentials: 'same-origin'});
                const result = await responseJson(response);
                if (current !== sequence) return;
                if (!response.ok || !result.success) throw new Error(result.error || messages.RestoTransferFailed);
                selected = result.order;
            } catch (error) {
                if (current !== sequence) return;
                errorMessage = error.message || messages.RestoTransferFailed;
            }
            if (current === sequence) { loading = false; update(); }
        }
        open.addEventListener('click', function () {
            if (selected && !busy) {
                persist();
                window.parent.location.assign(config.posUrl + '?place=' + selected.source);
            }
        });
        move.addEventListener('click', function () {
            if (selected && selected.invoiceid && !loading && !busy) { moving = true; errorMessage = ''; update(); }
        });
        cancel.addEventListener('click', function () {
            if (!busy) { moving = false; errorMessage = ''; update(); }
        });
        close.addEventListener('click', function () { if (!busy) clear(); });
        // Place of the ticket currently open in TakePOS (the map is an iframe of index.php).
        function counterPlace() {
            try {
                const place = String(window.parent !== window && window.parent.place !== undefined ? window.parent.place : '');
                return /^0(-[0-9]+)?$/.test(place) ? place : null;
            } catch (error) { return null; }
        }
        async function moveCounter(id) {
            busy = true; errorMessage = ''; update();
            try {
                const body = new URLSearchParams({action: 'counterToTable', ajax: '1', token: config.token, counter: counterPlace(), destination: String(id)});
                const response = await fetch(config.url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: body.toString()});
                const result = await responseJson(response);
                if (!response.ok || !result.success) throw new Error(result.error || messages.RestoTransferFailed);
                window.parent.location.assign(result.url);
            } catch (error) {
                busy = false; errorMessage = error.message || messages.RestoTransferFailed; update();
            }
        }
        document.addEventListener('dblclick', function (event) {
            if (!config.tableTransfer || !config.doubleClickOpen || moving || busy) return;
            const table = event.target.closest && event.target.closest('.tablediv');
            if (!table || !table.classList.contains('red')) return;
            const id = Number(table.id.replace('tablename', ''));
            if (!Number.isInteger(id) || id < 1) return;
            event.preventDefault(); event.stopImmediatePropagation();
            clear(); // Invalidate a pending selection lookup before opening the order.
            window.parent.location.assign(config.posUrl + '?place=' + id);
        }, true);
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && selected && !busy) {
                event.preventDefault(); event.stopImmediatePropagation();
                if (moving) { moving = false; errorMessage = ''; update(); } else clear();
            }
        }, true);
        new MutationObserver(decorate).observe(document.body, {childList: true});
        document.addEventListener('click', async function (event) {
            const table = event.target.closest && event.target.closest('.tablediv');
            if (!table) {
                if (event.target === document.body && selected && !moving && !busy) clear();
                return;
            }
            const id = Number(table.id.replace('tablename', ''));
            if (!Number.isInteger(id) || id < 1) return;
            // Free tables keep their native single-click opening outside transfer mode.
            if (!moving && !table.classList.contains('red') && !busy) {
                clear();
                // Counter ticket open: carry it to the chosen free table instead of opening an empty one.
                if (config.counterToTable && counterPlace() !== null) {
                    event.preventDefault(); event.stopImmediatePropagation();
                    await moveCounter(id);
                }
                return;
            }
            if (!config.tableTransfer) return;
            event.preventDefault(); event.stopImmediatePropagation();
            if (busy) return;
            if (!moving) {
                if (selected && selected.source === id && (loading || selected.invoiceid)) return;
                await select(table, id); return;
            }
            if (id === selected.source) return;
            if (table.classList.contains('red')) { errorMessage = messages.RestoTransferDestinationBusy; update(); return; }
            busy = true; errorMessage = ''; update();
            try {
                // Destination click executes the explicit move action; no second confirmation dialog.
                const body = new URLSearchParams({action: 'transfer', ajax: '1', token: config.token, invoiceid: String(selected.invoiceid), source: String(selected.source), destination: String(id)});
                const response = await fetch(config.url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: body.toString()});
                const result = await responseJson(response);
                if (!response.ok || !result.success) {
                    if (result.code === 'RestoTransferDestinationBusy') table.classList.add('red');
                    throw new Error(result.error || messages.RestoTransferFailed);
                }
                moving = false; persist();
                window.parent.location.assign(result.url);
            } catch (error) {
                busy = false; errorMessage = error.message || messages.RestoTransferFailed; update();
            }
        }, true);
        update();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mount);
    else mount();
}());
