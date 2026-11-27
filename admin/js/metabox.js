/* LXPG Admin — Photo Details metabox */
(function () {
    'use strict';

    // ── Base chip field ──────────────────────────────────────────────────────

    class ChipField {
        constructor(el) {
            this.el       = el;
            this.taxonomy = el.dataset.taxonomy;
            this.allTerms = (lxpgMetabox.allTerms[this.taxonomy] || [])
                               .slice()
                               .sort((a, b) => a.name.localeCompare(b.name));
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
            this._syncInputs();
        }

        _syncInputs() {
            this.el.querySelectorAll('input[type=hidden]').forEach(i => i.remove());
            const fieldName = this.el.dataset.name || this.taxonomy;
            this.selected.forEach(term => {
                const input = document.createElement('input');
                input.type  = 'hidden';
                input.name  = `lxpg_tax[${fieldName}][]`;
                input.value = term.id;
                this.el.appendChild(input);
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
            this.input.value    = '';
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

        _bindEvents() {
            this.input.addEventListener('input', () => this._openDropdown(this.input.value));
            this.input.addEventListener('focus', () => this._openDropdown(this.input.value));

            this.input.addEventListener('keydown', e => {
                if (e.key === 'Escape') { this.dropdown.hidden = true; this.input.blur(); }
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
    // Filters its available options to children of the currently selected
    // parent categories. Auto-removes selected subcategories when their parent
    // is deselected.

    class SubcategoryChipField extends ChipField {
        constructor(el, categoryField) {
            super(el);
            this.categoryField = categoryField;
            this._updateFromCategories();
            categoryField.el.addEventListener('lxpg:change', () => this._updateFromCategories());
        }

        _updateFromCategories() {
            const parentIds   = new Set(this.categoryField.selected.map(t => t.id));
            const allChildren = lxpgMetabox.allTerms['lxpg_category_children'] || [];

            this.allTerms = allChildren
                .filter(t => parentIds.has(t.parent))
                .sort((a, b) => a.name.localeCompare(b.name));

            // Drop any selected subcategory whose parent category was removed.
            this.selected = this.selected.filter(s => {
                const term = allChildren.find(t => t.id === s.id);
                return term && parentIds.has(term.parent);
            });

            this._renderChips();
            if (!this.dropdown.hidden) this._openDropdown(this.input.value);
        }
    }

    // ── Keyword chip field ───────────────────────────────────────────────────
    // Extends ChipField to allow free-text entry: typing a value and pressing
    // comma (or Enter with no matching suggestion) creates a new term pill.
    // New terms are submitted via lxpg_new_keywords[] and created on save.

    class KeywordChipField extends ChipField {
        constructor(el) {
            super(el);
            this._newCounter = -1; // negative pseudo-IDs for unsaved terms
        }

        _syncInputs() {
            this.el.querySelectorAll('input[type=hidden]').forEach(i => i.remove());
            const fieldName = this.el.dataset.name || this.taxonomy;
            this.selected.forEach(term => {
                const input = document.createElement('input');
                input.type  = 'hidden';
                if (term.isNew) {
                    // Submitted separately so the save handler can wp_insert_term.
                    input.name  = 'lxpg_new_keywords[]';
                    input.value = term.name;
                } else {
                    input.name  = `lxpg_tax[${fieldName}][]`;
                    input.value = term.id;
                }
                this.el.appendChild(input);
            });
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
            this._syncInputs();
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

            // Show a "Create 'X'" affordance when there's text but no exact match.
            const exactMatch = q && this.allTerms.find(t => t.name.toLowerCase() === q);
            const alreadySel = q && this.selected.find(s => s.name.toLowerCase() === q);
            if (q && !exactMatch && !alreadySel) {
                const create        = this._el('div', 'lxpg-term-option lxpg-term-option--create');
                create.textContent  = `Create “${filter.trim()}”`;
                create.dataset.create = filter.trim();
                this.dropdown.appendChild(create);
            }

            this.dropdown.hidden = this.dropdown.children.length === 0;
        }

        _addNewKeyword(name) {
            name = name.trim();
            if (!name) return;
            // Reuse an existing term if the name matches exactly (case-insensitive).
            const existing = this.allTerms.find(t => t.name.toLowerCase() === name.toLowerCase());
            if (existing) { this._addTerm(existing.id, existing.name); return; }
            // Skip if already in the selected list.
            if (this.selected.find(s => s.name.toLowerCase() === name.toLowerCase())) return;

            this.selected.push({ id: this._newCounter--, name, isNew: true });
            this.input.value    = '';
            this.dropdown.hidden = true;
            this._renderChips();
            this.input.focus();
        }

        // Full override — keyword field needs comma + "Create X" handling.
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
                        // "Create X" option in the dropdown
                        if (first.dataset.create) {
                            this._addNewKeyword(first.dataset.create);
                        } else {
                            this._addTerm(parseInt(first.dataset.id, 10), first.dataset.name);
                        }
                    } else if (this.input.value.trim()) {
                        // No dropdown options at all — create from raw input.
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
                if (opt.dataset.create) {
                    this._addNewKeyword(opt.dataset.create);
                } else {
                    this._addTerm(parseInt(opt.dataset.id, 10), opt.dataset.name);
                }
            });

            this.chipsEl.addEventListener('click', e => {
                const btn = e.target.closest('.lxpg-chip-remove');
                if (btn) this._removeTerm(parseInt(btn.dataset.id, 10));
            });

            document.addEventListener('click', e => {
                if (!this.el.contains(e.target)) this.dropdown.hidden = true;
            });
        }
    }

    // ── Init ─────────────────────────────────────────────────────────────────

    document.addEventListener('DOMContentLoaded', () => {
        const catEl    = document.querySelector('.lxpg-chip-field[data-taxonomy="lxpg_category_parents"]');
        const subcatEl = document.querySelector('.lxpg-chip-field[data-taxonomy="lxpg_category_children"]');
        const kwEl     = document.querySelector('.lxpg-chip-field[data-taxonomy="lxpg_keyword"]');

        const catField = catEl ? new ChipField(catEl) : null;
        if (subcatEl && catField) new SubcategoryChipField(subcatEl, catField);
        if (kwEl) new KeywordChipField(kwEl);

        // Any other chip fields on the page use the base class.
        document.querySelectorAll('.lxpg-chip-field').forEach(el => {
            if (el !== catEl && el !== subcatEl && el !== kwEl) new ChipField(el);
        });
    });
})();
