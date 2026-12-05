(() => {
    const init = () => {
        const field = document.querySelector('[data-device-model-field]');
        const form = field?.closest('form');
        const vendor = form?.querySelector('[name="vendor"]');
        const deviceKind = form?.querySelector('[name="device_kind"]');
        const input = field?.querySelector('[name="model"]');
        const list = field?.querySelector('[role="listbox"]');
        const data = form?.querySelector('#device-model-catalog-data');
        if (!field || !vendor || !deviceKind || !input || !list || !data) return;

        let catalog;
        try {
            catalog = JSON.parse(data.textContent);
        } catch {
            return;
        }

        let options = [];
        let activeIndex = -1;
        const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .toUpperCase().replace(/[^A-Z0-9]/g, '');

        const close = () => {
            list.hidden = true;
            list.replaceChildren();
            options = [];
            activeIndex = -1;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        };

        const updatePlaceholder = () => {
            const example = catalog[vendor.value]?.[deviceKind.value]?.current?.[0];
            input.placeholder = example ? `Ex.: ${example}` : 'Digite o modelo';
        };

        const select = value => {
            input.value = value;
            close();
            input.focus();
        };

        const highlight = index => {
            if (!options.length) return;
            activeIndex = (index + options.length) % options.length;
            options.forEach((option, position) => {
                option.classList.toggle('is-active', position === activeIndex);
                option.setAttribute('aria-selected', position === activeIndex ? 'true' : 'false');
            });
            input.setAttribute('aria-activedescendant', options[activeIndex].id);
            options[activeIndex].scrollIntoView({block: 'nearest'});
        };

        const render = () => {
            close();
            const groups = catalog[vendor.value]?.[deviceKind.value];
            if (!groups) return;
            const query = normalize(input.value.trim());
            const seen = new Set();
            const sections = [
                ['current', 'Modelos atuais'],
                ['legacy', 'Linhas anteriores'],
                ['known', 'Já cadastrados'],
            ];
            let count = 0;
            for (const [key, label] of sections) {
                const matches = (groups[key] || []).filter(model => {
                    const normalized = normalize(model);
                    if (!normalized.includes(query) || seen.has(normalized)) return false;
                    seen.add(normalized);
                    return true;
                }).sort((a, b) => {
                    const aStarts = normalize(a).startsWith(query);
                    const bStarts = normalize(b).startsWith(query);
                    return Number(bStarts) - Number(aStarts);
                });
                if (!matches.length) continue;

                const heading = document.createElement('div');
                heading.className = 'device-model-options__heading';
                heading.textContent = label;
                heading.setAttribute('role', 'presentation');
                list.append(heading);

                for (const model of matches) {
                    if (count >= 60) break;
                    const option = document.createElement('div');
                    option.id = `device-model-option-${count}`;
                    option.className = 'device-model-options__item';
                    option.setAttribute('role', 'option');
                    option.setAttribute('aria-selected', 'false');
                    option.textContent = model;
                    option.addEventListener('pointerdown', event => {
                        event.preventDefault();
                        select(model);
                    });
                    list.append(option);
                    options.push(option);
                    count++;
                }
            }
            if (!count) {
                close();
                return;
            }
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        };

        input.addEventListener('focus', render);
        input.addEventListener('input', render);
        input.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                if (list.hidden) render();
                if (options.length) {
                    event.preventDefault();
                    highlight(activeIndex < 0
                        ? (event.key === 'ArrowDown' ? 0 : options.length - 1)
                        : activeIndex + (event.key === 'ArrowDown' ? 1 : -1));
                }
            } else if (event.key === 'Enter' && activeIndex >= 0) {
                event.preventDefault();
                select(options[activeIndex].textContent);
            } else if (event.key === 'Escape' || event.key === 'Tab') {
                close();
            }
        });
        input.addEventListener('blur', () => setTimeout(close, 100));
        const reset = () => {
            input.value = '';
            close();
            updatePlaceholder();
        };
        vendor.addEventListener('change', reset);
        deviceKind.addEventListener('change', reset);
        document.addEventListener('pointerdown', event => {
            if (!field.contains(event.target)) close();
        });
        updatePlaceholder();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, {once: true});
    } else {
        init();
    }
})();
