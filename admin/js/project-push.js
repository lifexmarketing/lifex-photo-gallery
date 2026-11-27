/* LXPG — Push to Photo Gallery from Project edit screen */
(function () {
    'use strict';

    if (typeof lxpgMetabox === 'undefined' || typeof lxpgPush === 'undefined') return;

    const FIELD_NAME = 'additional_images';

    let currentAttachmentId = null;
    let activeCatField      = null;
    let activeSubcatField   = null;
    let activeKwField       = null;
    let fetchController     = null;

    // ── Base chip field ──────────────────────────────────────────────────────
    // State-only variant: no hidden form inputs. Selected terms collected on push.

    class PushChipField {
        constructor(el, allTerms) {
            this.el       = el;
            this.allTerms = (allTerms || []).slice().sort((a, b) => a.name.localeCompare(b.name));
            this.selected = JSON.parse(el.dataset.assigned || '[]');
            this._build();
        }

        _build() {
            this.chipsEl  = this._el('div', 'lxpg-chips');
            this.input    = this._el('input', 'lxpg-chip-input');
            this.dropdown = this._el('div', 'lxpg-term-dropdown');

            this.input.type         = 'text';
            this.input.placeholder  = 'Add…';
            this.input.autocomplete = 'off';
            this.input.spellcheck   = false;
            this.dropdown.hidden    = true;

            this.el.appendChild(this.chipsEl);
            this.el.appendChild(this.input);
            this.el.appendChild(this.dropdown);

            this._renderChips();
            this._bindEvents();
        }

        _renderChips() {
            this.chipsEl.innerHTML = '';
            this.selected.forEach(term => {
                const chip = this._el('span', 'lxpg-chip');
                chip.innerHTML =
                    `<span class="lxpg-chip-label">${this._esc(term.name)}</span>` +
                    `<button type="button" class="lxpg-chip-remove" data-id="${term.id}" aria-label="Remove ${this._esc(term.name)}">×</button>`;
                this.chipsEl.appendChild(chip);
            });
        }

        _openDropdown(filter) {
            const q         = (filter || '').toLowerCase().trim();
            const available = this.allTerms.filter(t =>
                (!q || t.name.toLowerCase().includes(q)) &&
                !this.selected.find(s => s.id === t.id)
            );

            this.dropdown.innerHTML = '';
            if (!available.length) { this.dropdown.hidden = true; return; }

            available.slice(0, 25).forEach(term => {
                const opt        = this._el('div', 'lxpg-term-option');
                opt.textContent  = term.name;
                opt.dataset.id   = term.id;
                opt.dataset.name = term.name;
                this.dropdown.appendChild(opt);
            });

            this.dropdown.hidden = false;
        }

        _addTerm(id, name) {
            if (this.selected.find(s => s.id === id)) return;
            this.selected.push({ id, name });
            this.input.value     = '';
            this.dropdown.hidden = true;
            this._renderChips();
            this.input.focus();
            this.el.dispatchEvent(new CustomEvent('lxpg:change', { bubbles: true }));
        }

        _removeTerm(id) {
            this.selected = this.selected.filter(s => s.id !== id);
            this._renderChips();
            this.el.dispatchEvent(new CustomEvent('lxpg:change', { bubbles: true }));
        }

        setSelected(terms) {
            this.selected = terms || [];
            this._renderChips();
            this.el.dispatchEvent(new CustomEvent('lxpg:change', { bubbles: true }));
        }

        getSelected() { return this.selected; }

        _bindEvents() {
            this.input.addEventListener('input', () => this._openDropdown(this.input.value));
            this.input.addEventListener('focus', () => this._openDropdown(this.input.value));

            this.input.addEventListener('keydown', e => {
                if (e.key === 'Escape') { this.dropdown.hidden = true; this.input.blur(); return; }
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const first = this.dropdown.querySelector('.lxpg-term-option');
                    if (first) this._addTerm(parseInt(first.dataset.id, 10), first.dataset.name);
                }
            });

            this.el.addEventListener('click', e => {
                if (e.target === this.el || e.target === this.chipsEl) this.input.focus();
            });

            this.dropdown.addEventListener('mousedown', e => {
                const opt = e.target.closest('.lxpg-term-option');
                if (!opt) return;
                e.preventDefault();
                this._addTerm(parseInt(opt.dataset.id, 10), opt.dataset.name);
            });

            this.chipsEl.addEventListener('click', e => {
                const btn = e.target.closest('.lxpg-chip-remove');
                if (btn) this._removeTerm(parseInt(btn.dataset.id, 10));
            });

            document.addEventListener('click', e => {
                if (!this.el.contains(e.target)) this.dropdown.hidden = true;
            });
        }

        _el(tag, cls) {
            const el = document.createElement(tag);
            el.className = cls;
            return el;
        }

        _esc(str) {
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }
    }

    // ── Subcategory chip field ───────────────────────────────────────────────
    // Filters available options to children of the currently selected parents.
    // Auto-drops subcategories when their parent is removed.

    class PushSubcatChipField extends PushChipField {
        constructor(el, parentField) {
            const allChildren = lxpgMetabox.allTerms.lxpg_category_children || [];
            super(el, []);
            this._allChildren = allChildren;
            this._parentField = parentField;
            this._updateFromParents();
            parentField.el.addEventListener('lxpg:change', () => this._updateFromParents());
        }

        _updateFromParents() {
            const parentIds = new Set(this._parentField.getSelected().map(t => t.id));

            this.allTerms = this._allChildren
                .filter(t => parentIds.has(t.parent))
                .sort((a, b) => a.name.localeCompare(b.name));

            this.selected = this.selected.filter(s => {
                const term = this._allChildren.find(t => t.id === s.id);
                return term && parentIds.has(term.parent);
            });

            this._renderChips();
            if (!this.dropdown.hidden) this._openDropdown(this.input.value);
        }
    }

    // ── Keyword chip field ───────────────────────────────────────────────────
    // Allows free-text comma entry; new terms tracked separately for AJAX submission.

    class PushKeywordChipField extends PushChipField {
        constructor(el) {
            super(el, lxpgMetabox.allTerms.lxpg_keyword || []);
            this._newCounter = -1;
        }

        _renderChips() {
            this.chipsEl.innerHTML = '';
            this.selected.forEach(term => {
                const cls  = 'lxpg-chip' + (term.isNew ? ' lxpg-chip--new' : '');
                const chip = this._el('span', cls);
                chip.innerHTML =
                    `<span class="lxpg-chip-label">${this._esc(term.name)}</span>` +
                    `<button type="button" class="lxpg-chip-remove" data-id="${term.id}" aria-label="Remove ${this._esc(term.name)}">×</button>`;
                this.chipsEl.appendChild(chip);
            });
        }

        _openDropdown(filter) {
            const q         = (filter || '').toLowerCase().trim();
            const available = this.allTerms.filter(t =>
                (!q || t.name.toLowerCase().includes(q)) &&
                !this.selected.find(s => s.id === t.id)
            );

            this.dropdown.innerHTML = '';

            available.slice(0, 25).forEach(term => {
                const opt        = this._el('div', 'lxpg-term-option');
                opt.textContent  = term.name;
                opt.dataset.id   = term.id;
                opt.dataset.name = term.name;
                this.dropdown.appendChild(opt);
            });

            const exactMatch = q && this.allTerms.find(t => t.name.toLowerCase() === q);
            const alreadySel = q && this.selected.find(s => s.name.toLowerCase() === q);
            if (q && !exactMatch && !alreadySel) {
                const create          = this._el('div', 'lxpg-term-option lxpg-term-option--create');
                create.textContent    = `Create “${filter.trim()}”`;
                create.dataset.create = filter.trim();
                this.dropdown.appendChild(create);
            }

            this.dropdown.hidden = this.dropdown.children.length === 0;
        }

        _addNewKeyword(name) {
            name = name.trim();
            if (!name) return;
            const existing = this.allTerms.find(t => t.name.toLowerCase() === name.toLowerCase());
            if (existing) { this._addTerm(existing.id, existing.name); return; }
            if (this.selected.find(s => s.name.toLowerCase() === name.toLowerCase())) return;
            this.selected.push({ id: this._newCounter--, name, isNew: true });
            this.input.value     = '';
            this.dropdown.hidden = true;
            this._renderChips();
            this.input.focus();
        }

        _bindEvents() {
            this.input.addEventListener('input', () => {
                if (this.input.value.includes(',')) {
                    const parts      = this.input.value.split(',');
                    this.input.value = parts.pop().trimStart();
                    parts.forEach(p => this._addNewKeyword(p));
                }
                this._openDropdown(this.input.value);
            });

            this.input.addEventListener('focus', () => this._openDropdown(this.input.value));

            this.input.addEventListener('keydown', e => {
                if (e.key === 'Escape') { this.dropdown.hidden = true; this.input.blur(); return; }
                if (e.key === ',' || e.key === 'Enter') {
                    e.preventDefault();
                    const first = this.dropdown.querySelector('.lxpg-term-option');
                    if (first) {
                        first.dataset.create
                            ? this._addNewKeyword(first.dataset.create)
                            : this._addTerm(parseInt(first.dataset.id, 10), first.dataset.name);
                    } else if (this.input.value.trim()) {
                        this._addNewKeyword(this.input.value);
                    }
                }
            });

            this.el.addEventListener('click', e => {
                if (e.target === this.el || e.target === this.chipsEl) this.input.focus();
            });

            this.dropdown.addEventListener('mousedown', e => {
                const opt = e.target.closest('.lxpg-term-option');
                if (!opt) return;
                e.preventDefault();
                opt.dataset.create
                    ? this._addNewKeyword(opt.dataset.create)
                    : this._addTerm(parseInt(opt.dataset.id, 10), opt.dataset.name);
            });

            this.chipsEl.addEventListener('click', e => {
                const btn = e.target.closest('.lxpg-chip-remove');
                if (btn) this._removeTerm(parseInt(btn.dataset.id, 10));
            });

            document.addEventListener('click', e => {
                if (!this.el.contains(e.target)) this.dropdown.hidden = true;
            });
        }

        getExistingIds()  { return this.selected.filter(s => !s.isNew).map(s => s.id); }
        getNewNames()     { return this.selected.filter(s =>  s.isNew).map(s => s.name); }
    }

    // ── Panel ────────────────────────────────────────────────────────────────

    function buildPanel() {
        const panel = document.createElement('div');
        panel.id        = 'lxpg-push-panel';
        panel.className = 'lxpg-push-panel';
        const city  = (lxpgPush.projectCity  || '').trim();
        const state = (lxpgPush.projectState || '').trim();
        const locationLabel = city
            ? city + (state ? ', ' + state : '')
            : '—';

        panel.innerHTML =
            '<div class="lxpg-push-heading">Photo Gallery</div>' +
            '<div class="lxpg-field">' +
                '<label class="lxpg-field-label">Location</label>' +
                '<span class="lxpg-push-location-val">' + locationLabel + '</span>' +
            '</div>' +
            '<div class="lxpg-field">' +
                '<label class="lxpg-field-label">Categories</label>' +
                '<div class="lxpg-chip-field" id="lxpg-push-cats" data-assigned="[]"></div>' +
            '</div>' +
            '<div class="lxpg-field">' +
                '<label class="lxpg-field-label">Subcategories</label>' +
                '<div class="lxpg-chip-field" id="lxpg-push-subcats" data-assigned="[]"></div>' +
            '</div>' +
            '<div class="lxpg-field">' +
                '<label class="lxpg-field-label">Keywords</label>' +
                '<div class="lxpg-chip-field" id="lxpg-push-kws" data-assigned="[]"></div>' +
            '</div>' +
            '<div class="lxpg-push-actions">' +
                '<button type="button" id="lxpg-push-btn" class="button button-primary">Push to Photo Gallery</button>' +
                '<span id="lxpg-push-status" class="lxpg-push-status"></span>' +
            '</div>';
        return panel;
    }

    // ── Inject panel into ACF gallery side ───────────────────────────────────

    function injectIntoSide(side) {
        if (!currentAttachmentId) return;
        if (side.querySelector('#lxpg-push-panel')) return;

        const panel    = buildPanel();
        const sideData = side.querySelector('.acf-gallery-side-data');
        const inner    = side.querySelector('.acf-gallery-side-inner');
        const toolbar  = inner && inner.querySelector('.acf-gallery-toolbar');

        // Append inside .acf-gallery-side-data so our panel flows after the
        // existing form fields regardless of the parent container's layout.
        if (sideData) {
            sideData.appendChild(panel);
        } else if (toolbar) {
            inner.insertBefore(panel, toolbar);
        } else if (inner) {
            inner.appendChild(panel);
        } else {
            side.appendChild(panel);
        }

        activeCatField = new PushChipField(
            panel.querySelector('#lxpg-push-cats'),
            lxpgMetabox.allTerms.lxpg_category_parents || []
        );
        activeSubcatField = new PushSubcatChipField(
            panel.querySelector('#lxpg-push-subcats'),
            activeCatField
        );
        activeKwField = new PushKeywordChipField(
            panel.querySelector('#lxpg-push-kws')
        );

        panel.querySelector('#lxpg-push-btn').addEventListener('click', handlePush);

        loadTermsForAttachment(currentAttachmentId, panel);
    }

    // ── Load existing gallery terms for the selected attachment ──────────────

    function loadTermsForAttachment(attachmentId, panel) {
        if (fetchController) fetchController.abort();
        fetchController = new AbortController();

        const url =
            `${lxpgPush.ajaxUrl}?action=lxpg_get_attachment_lxpg_terms` +
            `&attachment_id=${attachmentId}&nonce=${lxpgPush.nonce}`;

        fetch(url, { signal: fetchController.signal })
            .then(r => r.json())
            .then(data => {
                fetchController = null;
                if (!data.success) return;
                const { parentCats, childCats, keywords, isGallery } = data.data;

                // Set parents first — triggers subcategory allTerms update via lxpg:change.
                activeCatField.setSelected(parentCats);
                activeSubcatField.setSelected(childCats);
                activeKwField.setSelected(keywords);

                if (isGallery) {
                    const statusEl = panel.querySelector('#lxpg-push-status');
                    statusEl.textContent  = '✓ In photo gallery';
                    statusEl.className    = 'lxpg-push-status lxpg-push-status--in';
                }
            })
            .catch(err => {
                if (err.name !== 'AbortError') console.error('LXPG project push: failed to load terms', err);
            });
    }

    // ── Handle push button click ─────────────────────────────────────────────

    function handlePush() {
        if (!currentAttachmentId) return;

        const btn      = document.getElementById('lxpg-push-btn');
        const statusEl = document.getElementById('lxpg-push-status');

        if (!activeCatField || activeCatField.getSelected().length === 0) {
            statusEl.textContent = 'Select at least one category first.';
            statusEl.className   = 'lxpg-push-status lxpg-push-status--err';
            return;
        }

        btn.disabled          = true;
        statusEl.textContent  = 'Saving…';
        statusEl.className    = 'lxpg-push-status';

        const allCatIds  = [
            ...activeCatField.getSelected().map(t => t.id),
            ...activeSubcatField.getSelected().map(t => t.id),
        ];
        const kwIds      = activeKwField.getExistingIds();
        const newKwNames = activeKwField.getNewNames();

        const body = new URLSearchParams({
            action:        'lxpg_push_to_gallery',
            nonce:         lxpgPush.nonce,
            attachment_id: currentAttachmentId,
            project_id:    lxpgPush.projectId,
        });
        allCatIds.forEach(id    => body.append('cat_ids[]',      id));
        kwIds.forEach(id         => body.append('kw_ids[]',       id));
        newKwNames.forEach(name  => body.append('new_kw_names[]', name));

        fetch(lxpgPush.ajaxUrl, { method: 'POST', body })
            .then(r => r.json())
            .then(data => {
                btn.disabled = false;
                if (data.success) {
                    statusEl.textContent = data.data.message;
                    statusEl.className   = 'lxpg-push-status lxpg-push-status--ok';
                } else {
                    statusEl.textContent = data.data || 'Error — try again.';
                    statusEl.className   = 'lxpg-push-status lxpg-push-status--err';
                }
            })
            .catch(() => {
                btn.disabled         = false;
                statusEl.textContent = 'Network error — try again.';
                statusEl.className   = 'lxpg-push-status lxpg-push-status--err';
            });
    }

    // ── Init ─────────────────────────────────────────────────────────────────

    document.addEventListener('DOMContentLoaded', () => {
        // Observe document.body so we never watch a stale reference —
        // ACF's Backbone init replaces inner DOM after DOMContentLoaded.
        // Re-query for the field and side panel fresh on every callback.
        const observer = new MutationObserver(() => {
            const field = document.querySelector(`.acf-field[data-name="${FIELD_NAME}"]`);
            if (!field) return;
            const side = field.querySelector('.acf-gallery-side');
            if (!side || !side.firstElementChild) return;
            if (side.querySelector('#lxpg-push-panel')) return;

            // Read attachment ID directly from ACF's rendered Edit link.
            const editLink = side.querySelector('a.acf-gallery-edit[data-id]');
            if (!editLink) return;
            const parsed = parseInt(editLink.dataset.id, 10);
            if (!parsed) return;
            currentAttachmentId = parsed;

            injectIntoSide(side);
        });

        observer.observe(document.body, { childList: true, subtree: true });
    });
})();
