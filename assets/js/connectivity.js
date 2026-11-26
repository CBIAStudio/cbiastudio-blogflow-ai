/* global cbiaConnectivity */
(() => {
    'use strict';

    const form = document.querySelector('#cbia-connect-form');
    if (!form || typeof cbiaConnectivity === 'undefined') return;
    const labels = cbiaConnectivity;
    const config = form.querySelector('[data-grants]');
    const tools = Array.from(form.querySelectorAll('[data-tool]'));
    const channels = Array.from(form.querySelectorAll('[data-channel]'));
    const selected = new Map();
    const search = form.querySelector('[data-user-search]');
    const role = form.querySelector('[data-user-role]');
    const results = form.querySelector('[data-user-results]');
    const selectedList = form.querySelector('[data-user-selected]');
    const preview = form.querySelector('[data-permission-preview]');
    const grants = JSON.parse(config.value);
    const baseline = new FormData(form);
    let searchTimer;
    let searchRequest;
    let saving = false;

    async function request(action, data, signal) {
        const body = new URLSearchParams({ action, nonce: labels.nonce, ...data });
        const response = await fetch(labels.ajax, { method: 'POST', body, credentials: 'same-origin', signal });
        if (!response.ok) throw new Error(labels.requestError);
        const result = await response.json();
        if (!result.success) throw new Error(labels.requestError);
        return result.data;
    }

    function canGrant(user, tool) {
        return tool.dataset.available === '1' && user.caps.includes(tool.dataset.cap);
    }

    function writeGrants(tool, enabled) {
        const ids = new Set(grants[tool.dataset.tool] || []);
        selected.forEach(user => {
            if (!enabled || canGrant(user, tool)) {
                if (enabled) ids.add(user.id);
                else ids.delete(user.id);
            }
        });
        grants[tool.dataset.tool] = [...ids];
    }

    function renderPermissions() {
        config.value = JSON.stringify(grants);
        let count = 0;
        const effective = channels.map(() => 0);
        const users = [...selected.values()];
        tools.forEach(tool => {
            const ids = grants[tool.dataset.tool] || [];
            const granted = users.filter(user => ids.includes(user.id)).length;
            tool.checked = users.length > 0 && granted === users.length;
            tool.indeterminate = granted > 0 && !tool.checked;
            tool.disabled = !users.some(user => canGrant(user, tool)) && !granted;
            const capable = users.some(user => ids.includes(user.id) && canGrant(user, tool));
            if (capable) {
                count++;
                const modes = tool.dataset.modes.split(' ');
                channels.forEach((channel, index) => {
                    if (!channel.querySelector('[data-mode="read"]').checked) return;
                    if (modes[0] === 'read' || channel.querySelector('[data-mode="write"]').checked) {
                        if (modes.slice(1).every(mode => channel.querySelector('[data-mode="' + mode + '"]').checked)) {
                            effective[index]++;
                        }
                    }
                });
            }
            tool.closest('label').querySelector('[data-grant-count]').textContent = users.length
                ? labels.preview.replace('%1$d', granted).replace('%2$d', users.length)
                : '';
        });
        preview.textContent = selected.size
            ? (count ? effective.map((number, index) => labels.channelNames[index] + ' — ' + number).join(' · ') : labels.noPermissions)
            : labels.selectUser;
    }

    function updateSelected() {
        selectedList.replaceChildren();
        selected.forEach(user => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'button cbia-connect-selected';
            button.textContent = user.name + ' ×';
            button.addEventListener('click', () => {
                selected.delete(user.id);
                updateSelected();
                const checkbox = results.querySelector('[data-user="' + user.id + '"]');
                if (checkbox) checkbox.focus();
                else search.focus();
            });
            selectedList.append(button);
        });
        results.querySelectorAll('[data-user]').forEach(input => {
            input.checked = selected.has(Number(input.dataset.user));
        });
        renderPermissions();
    }

    async function findUsers() {
        if (searchRequest) searchRequest.abort();
        searchRequest = new AbortController();
        results.setAttribute('aria-busy', 'true');
        try {
            const users = await request('cbia_connectivity_users', { search: search.value, role: role.value }, searchRequest.signal);
            results.replaceChildren();
            if (users.length === 0) results.textContent = labels.emptyUsers;
            for (const user of users) {
                user.id = Number(user.id);
                const item = document.createElement('label');
                const input = document.createElement('input');
                const description = document.createElement('span');
                const roleName = document.createElement('small');
                input.type = 'checkbox';
                input.dataset.user = user.id;
                input.checked = selected.has(user.id);
                description.textContent = user.name;
                roleName.textContent = user.roles.join(', ');
                description.append(roleName);
                input.addEventListener('change', () => {
                    if (input.checked) selected.set(user.id, user);
                    else selected.delete(user.id);
                    updateSelected();
                });
                item.append(input, description);
                results.append(item);
            }
        } catch (error) {
            if (error.name !== 'AbortError') results.textContent = labels.requestError;
        } finally {
            results.removeAttribute('aria-busy');
        }
    }

    search.addEventListener('input', () => {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(findUsers, 240);
    });
    role.addEventListener('change', findUsers);

    form.addEventListener('change', event => {
        if (event.target.matches('[data-tool]')) writeGrants(event.target, event.target.checked);
        if (event.target.matches('[data-mode="read"]')) {
            const status = event.target.closest('[data-channel]').querySelector('[data-channel-status]');
            status.classList.toggle('is-on', event.target.checked);
            status.textContent = event.target.checked ? labels.enabled : labels.disabled;
        }
        if (event.target.matches('[data-tool], [data-mode]')) renderPermissions();
    });
    form.addEventListener('click', async event => {
        const button = event.target.closest('button[type="button"]');
        if (!button) return;
        if (button.dataset.check) {
            const result = button.closest('[data-channel]').querySelector('[data-check-result]');
            button.disabled = true;
            result.textContent = labels.loading;
            try {
                const response = await request('cbia_connectivity_check', { channel: button.dataset.check });
                result.textContent = response.message;
            } catch {
                result.textContent = labels.requestError;
            } finally {
                button.disabled = false;
            }
        }
        if (button.dataset.groupToggle && selected.size) {
            button.closest('[data-group]').querySelectorAll('[data-tool]').forEach(tool => {
                writeGrants(tool, button.dataset.groupToggle === '1');
            });
            renderPermissions();
        }
        const profile = button.dataset.profile;
        if (!profile || !selected.size) return;
        if (profile === 'custom') {
            const group = form.querySelector('[data-group]');
            group.open = true;
            group.querySelector('summary').focus();
            return;
        }
        for (const tool of tools) {
            const modes = tool.dataset.modes.split(' ');
            const free = !modes.includes('paid');
            const canUse = modes[0] === 'read'
                || (profile === 'editorial' && free && !modes.includes('publish'))
                || (profile === 'publish' && free)
                || (profile === 'paid' && !modes.includes('publish'));
            writeGrants(tool, canUse);
        }
        renderPermissions();
    });

    form.addEventListener('submit', () => { saving = true; });
    window.addEventListener('beforeunload', event => {
        if (saving) return;
        const signature = data => new URLSearchParams(data).toString();
        if (signature(baseline) !== signature(new FormData(form))) {
            event.preventDefault();
            event.returnValue = true;
        }
    });

    form.querySelector('[data-save]').disabled = false;
    renderPermissions();
    findUsers();
})();
