/* One actual Builder module, with virtual inserter items for registered block types. */
((api, config, modules) => {
    'use strict';
    if (!api || !config || api.ModuleGutenberg) return;
    const isVirtual = slug => typeof slug === 'string' && slug.startsWith('gb-') && !!modules[slug]?.blockName;
    const blockTitle = name => Object.values(modules).find(item => item.blockName === name)?.name || (typeof name === 'string' && /^[a-z0-9-]+\/[a-z0-9-]+$/.test(name) ? name.split('/')[1].replace(/(^|-)([a-z])/g, (_, separator, letter) => (separator ? ' ' : '') + letter.toUpperCase()) : (modules.gutenberg?.name || 'Gutenberg Blocks'));
    const originalClass = api.Module.getModuleClassName;
    const originalDefault = api.Module.getDefault;
    const originalInit = api.Module.initModule;

    api.ModuleGutenberg = class extends api.Module {
        static getGroup() { return []; } // The real module is not a separate inserter item.
        static getOptions() {
            return [
                {id: 'block_name', type: 'hidden', control: false},
                {id: 'block_content', type: 'gutenberg_editor', control: false},
                {type: 'custom_css_id', custom_css: 'custom_css_gutenberg'}
            ];
        }
        getName() { return 'G: ' + blockTitle(this.get('block_name')); }
        getExcerpt(settings) { return blockTitle((settings || this.get('mod_settings')).block_name); }
        async openLightbox() {
            // For an existing visual module, the native editor opens on the canvas.
            // New modules are mounted by visualPreview after the initial AJAX render.
            if (!api.isVisual) {
                // Backend settings are still being mounted (and may move between editor
                // documents). Open only after the Builder lightbox is fully visible.
                Themify.on('tb_opened_lightbox', () => {
                    if (api.activeModel === this) this._openBlockEditor?.();
                }, true);
            } else if (this.el.isConnected && this.el.querySelector(':scope > .module')) {
                this._openBlockEditor?.();
            }
        }
        async visualPreview(...args) {
            // AJAX preview replaces the module's children, including the iframe.
            this._closeBlockEditor?.();
            await super.visualPreview(...args);
            if (api.activeModel === this && !this._savingBlock) this._openBlockEditor?.();
        }
        async saveLightbox(settings, oldSettings) {
            const siteEdits = this._readSiteEdits?.() || this._siteDraft || {};
            const siteChanged = Object.keys(siteEdits).length > 0;
            if (siteChanged) {
                // Only commit the known site identity fields, through the normal permission-checked REST endpoint.
                const data = Object.fromEntries(['site_logo', 'site_icon', 'title', 'description'].filter(key => siteEdits[key] !== undefined).map(key => [key, siteEdits[key]]));
                try {
                    if (!config.settingsUrl || !config.settingsNonce) throw new Error('Site settings permission is required.');
                    const url = new URL(config.settingsUrl, window.location.href);
                    if (url.origin !== window.location.origin) throw new Error('Site settings URL is not same-origin.');
                    const response = await fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-WP-Nonce': config.settingsNonce}, body: JSON.stringify(data)});
                    if (!response.ok) {
                        const error = await response.json().catch(() => ({}));
                        throw new Error(error.message || 'Site settings could not be saved.');
                    }
                    delete this._siteDraft;
                } catch (error) {
                    this._reportSiteError?.(error.message);
                    throw error; // Keep the module open; never silently discard changes.
                }
            }
            this._savingBlock = true;
            if (this._blockDraft) {
                settings.block_name = this._blockDraft.name;
                settings.block_content = this._blockDraft.content;
            }
            this._closeBlockEditor?.();
            try {
                if (siteChanged || settings.block_content !== oldSettings.block_content || settings.block_name !== oldSettings.block_name) {
                    if (api.isVisual) {
                        await this.visualPreview({...settings});
                        const label = this.el.querySelector('.tb_data_mod_name');
                        if (label) label.innerHTML = 'G: ' + blockTitle(settings.block_name);
                    }
                    else {
                        this.backendLivePreview(settings);
                        const label = this.el.querySelector('.module_name');
                        if (label) label.innerHTML = 'G: ' + blockTitle(settings.block_name);
                    }
                }
            } finally {
                this._savingBlock = false;
            }
        }
    };
    class VirtualBlock extends api.ModuleGutenberg {
        static getGroup() { return ['gutenberg']; }
    }
    api.Module.getModuleClassName = function(slug) {
        return isVirtual(slug) ? VirtualBlock : originalClass.call(this, slug);
    };
    api.Module.getDefault = function(slug) {
        return isVirtual(slug) ? {block_name: modules[slug].blockName} : originalDefault.call(this, slug);
    };
    api.Module.initModule = function(fields) {
        if (isVirtual(fields.mod_name)) {
            fields = {...fields, mod_name: 'gutenberg', mod_settings: {...fields.mod_settings, block_name: modules[fields.mod_name].blockName}};
        }
        return originalInit.call(this, fields);
    };

    ThemifyConstructor.gutenberg_editor = {
        render(data, self) {
            const input = self.hidden.render({...data, type: 'hidden', control: false}, self);
            const owner = input.ownerDocument;
            const wrap = owner.createElement('div');
            wrap.append(input);
            const model = api.activeModel;
            if (!config.enabled || !config.url) {
                const note = owner.createElement('p');
                note.textContent = config.disabledLabel;
                wrap.append(note);
                return wrap;
            }
            const note = owner.createElement('p');
            note.setAttribute('role', 'status');
            note.hidden = true;
            wrap.append(note);
            let frame, messageWindow, listener, timer, documentTimer, preview, loader;
            const clearLoader = () => {
                loader?.remove();
                loader = null;
            };
            const showError = reason => {
                close();
                note.hidden = false;
                note.textContent = config.errorLabel + (reason ? ' (' + reason + ')' : '');
                console.error('[Themify Gutenberg]', reason || config.errorLabel);
            };
            const close = () => {
                clearTimeout(timer);
                clearTimeout(documentTimer);
                clearLoader();
                try { if (frame?.contentWindow?.tbGetSiteEdits) model._siteDraft = frame.contentWindow.tbGetSiteEdits(); } catch (error) { /* Frame can already be gone. */ }
                if (listener) messageWindow.removeEventListener('message', listener);
                frame?.remove();
                preview?.classList.remove('tf_hide');
                frame = messageWindow = listener = preview = null;
            };
            const open = () => {
                if (frame && !frame.isConnected) close();
                if (frame || api.activeModel !== model || !wrap.isConnected) return;
                note.hidden = true;
                note.textContent = '';
                const visual = api.isVisual && model.el.isConnected;
                if (api.isVisual && !visual) return;
                const host = visual ? model.el : wrap;
                const url = new URL(config.url, window.location.href);
                const nameInput = api.LightBox.el.querySelector('#block_name');
                messageWindow = host.ownerDocument.defaultView;
                if (url.origin !== messageWindow.location.origin) {
                    showError('The WordPress admin URL and Builder canvas have different origins.');
                    return;
                }
                frame = host.ownerDocument.createElement('iframe');
                frame.className = 'tb-block-editor-frame tb_disable_sorting';
                frame.title = config.editLabel;
                frame.width = '100%';
                frame.height = '420';
                let receivedReady = false;
                listener = e => {
                    if (e.origin !== url.origin || e.source !== frame?.contentWindow || !e.data || e.data.channel !== 'tb-gutenberg') return;
                    if (e.data.type === 'ready') {
                        receivedReady = true;
                        clearTimeout(documentTimer);
                        const draft = model._blockDraft;
                        frame.contentWindow.postMessage({channel: 'tb-gutenberg', type: 'init', name: draft?.name || nameInput?.value || model.get('block_name'), content: draft?.content ?? input.value, siteEdits: model._siteDraft}, url.origin);
                    } else if (e.data.type === 'loaded') {
                        clearTimeout(timer);
                        clearLoader();
                        note.hidden = true;
                        note.textContent = '';
                        if (visual) {
                            preview = model.el.querySelector(':scope > .module');
                            preview?.classList.add('tf_hide');
                        }
                    } else if (e.data.type === 'site-edits' && e.data.edits && typeof e.data.edits === 'object') {
                        model._siteDraft = e.data.edits;
                    } else if (e.data.type === 'change' && typeof e.data.content === 'string') {
                        const name = typeof e.data.name === 'string' ? e.data.name : (nameInput?.value || model.get('block_name'));
                        model._blockDraft = {name, content: e.data.content};
                        input.value = e.data.content;
                        if (nameInput) nameInput.value = name;
                        // Preserve the block when the settings panel is rebuilt or another tab is opened.
                        if (ThemifyConstructor.values) {
                            ThemifyConstructor.values.block_name = name;
                            ThemifyConstructor.values.block_content = e.data.content;
                        }
                    } else if (e.data.type === 'error') {
                        showError(typeof e.data.reason === 'string' ? e.data.reason : 'The native block editor reported an error.');
                    }
                };
                messageWindow.addEventListener('message', listener);
                const currentFrame = frame;
                const currentDocument = () => {
                    try {
                        const doc = currentFrame.contentDocument;
                        if (!doc) return {reason: 'The editor document is inaccessible. Check the iframe response and frame security headers.'};
                        if (doc.URL === 'about:blank') return {pending: true};
                        if (doc.getElementById('tb-block-editor')) return {valid: true};
                        // Do not include query strings (which contain the editor nonce) in errors.
                        const path = new URL(doc.URL).pathname;
                        const status = currentFrame.contentWindow.performance?.getEntriesByType('navigation')[0]?.responseStatus;
                        const detail = [status ? 'HTTP ' + status : '', path].filter(Boolean).join(', ');
                        return {reason: 'The editor request returned an unexpected document' + (detail ? ' (' + detail + ')' : '') + '. Check the admin-post.php response in Network.'};
                    } catch (error) {
                        return {reason: 'The editor frame was blocked or redirected. Check the admin-post.php response in Network.'};
                    }
                };
                frame.addEventListener('load', () => {
                    if (frame !== currentFrame || receivedReady) return;
                    clearTimeout(documentTimer);
                    const state = currentDocument();
                    if (state.pending || state.valid) return;
                    // A transient document/load event is not a failed editor request.
                    // Give the authenticated editor handshake priority over the DOM check.
                    documentTimer = setTimeout(() => {
                        if (frame !== currentFrame || receivedReady) return;
                        const state = currentDocument();
                        if (!state.pending && !state.valid) showError(state.reason);
                    }, 750);
                });
                timer = setTimeout(() => {
                    if (frame !== currentFrame) return;
                    const state = currentDocument();
                    showError(state.reason || 'The editor did not finish loading. Check the frame console and Network.');
                }, 30000);
                frame.src = url.href;
                loader = host.ownerDocument.createElement('div');
                loader.className = visual ? 'tb-block-editor-loading tf_abs' : 'tf_loader';
                loader.setAttribute('aria-hidden', 'true');
                if (visual) {
                    const circle = host.ownerDocument.createElement('span');
                    circle.className = 'tf_loader tf_abs_c';
                    loader.append(circle);
                }
                host.append(frame, loader);
            };
            // The pencil opens the editor automatically. If the Settings tab is
            // first built later (e.g. after opening Styling), start it then too.
            const onSettings = () => {
                if (wrap.isConnected && api.activeModel === model) open();
            };
            Themify.on('tb_editing_gutenberg_setting', onSettings, true);
            model._openBlockEditor = open;
            model._closeBlockEditor = close;
            model._readSiteEdits = () => {
                try { return frame?.contentWindow?.tbGetSiteEdits?.() ?? model._siteDraft; }
                catch (error) { return model._siteDraft; }
            };
            model._reportSiteError = reason => { note.hidden = false; note.textContent = reason; };
            Themify.on('themify_builder_lightbox_before_close', () => {
                Themify.off('tb_editing_gutenberg_setting', onSettings);
                close();
                delete model._openBlockEditor;
                delete model._closeBlockEditor;
                delete model._blockDraft;
                delete model._siteDraft;
                delete model._readSiteEdits;
                delete model._reportSiteError;
            }, true);
            return wrap;
        }
    };
})(window.tb_app, window.themifyBuilder?.gutenberg, window.themifyBuilder?.modules || {});
