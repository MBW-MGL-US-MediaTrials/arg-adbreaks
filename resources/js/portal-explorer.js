export function initializePortalExplorer(root) {
    const triggers = [...root.querySelectorAll('[data-explorer-trigger]')];
    const panels = [...root.querySelectorAll('[data-explorer-panel]')];
    const idle = root.querySelector('[data-explorer-idle]');
    const defaultPanel = idle ? null : panels[0];
    let active;
    let selected = defaultPanel;
    let closeTimer;

    function show(panel) {
        active = panel;
        panels.forEach((item) => { item.hidden = item !== panel; });
        triggers.forEach((trigger) => {
            trigger.setAttribute('aria-expanded', String(trigger.dataset.explorerTrigger === panel?.id));
        });
        if (idle) {
            idle.hidden = Boolean(panel);
        }
    }

    function restoreAfterPointerLeaves() {
        clearTimeout(closeTimer);
        closeTimer = setTimeout(() => {
            if (!active?.contains(document.activeElement) && !root.matches(':hover')) {
                show(selected);
            }
        }, 180);
    }

    triggers.forEach((trigger) => {
        const panel = panels.find((item) => item.id === trigger.dataset.explorerTrigger);
        trigger.setAttribute('role', 'button');
        trigger.setAttribute('aria-controls', panel.id);

        trigger.addEventListener('pointerenter', (event) => {
            if (event.pointerType === 'mouse' && !active?.contains(document.activeElement)) {
                show(panel);
            }
        });
        trigger.addEventListener('focus', () => show(panel));
        const open = () => {
            selected = panel;
            show(panel);
            panel.querySelector('a').focus();
        };
        trigger.addEventListener('click', (event) => {
            event.preventDefault();
            open();
        });
        trigger.addEventListener('keydown', (event) => {
            if (event.key === ' ') {
                event.preventDefault();
                open();
            }
        });
    });

    root.addEventListener('pointerleave', restoreAfterPointerLeaves);
    root.addEventListener('focusout', (event) => {
        if (!root.contains(event.relatedTarget) && !root.matches(':hover')) {
            show(selected);
        }
    });
    root.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && active) {
            if (active.contains(document.activeElement)) {
                triggers.find((trigger) => trigger.dataset.explorerTrigger === active.id).focus();
            }
            selected = null;
            show(selected);
        }
    });

    root.classList.add('explorer-ready');
    show(defaultPanel);
}
