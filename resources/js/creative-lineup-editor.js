import { formatTimecode } from './creative-break-marker.js';

/**
 * Turns a server-rendered lineup form into an editor: add, remove and reorder items and, for a test cell, positions.
 * A form with data-lineup-field holds one ordered list (a Creative pod) submitted as that field; otherwise each position is a break.
 * Items are Creatives unless data-item-noun names them (pods on a Content's breaks). With data-fixed-positions the positions
 * are the Content's breaks, so they keep their server-rendered labels and cannot be added or removed.
 * Without this script the form still works through the spare blank select in each list and the spare position.
 */
export function initializeCreativeLineupEditor(form) {
    const positionsList = form.querySelector('[data-positions]');
    const rowTemplate = form.querySelector('[data-row-template]');
    const warning = form.querySelector('[data-position-warning]');
    const expectedPositions = Number.parseInt(form.dataset.expectedPositions ?? '', 10);
    const field = form.dataset.lineupField;
    const noun = form.dataset.itemNoun ?? 'Creative';
    const fixedPositions = form.hasAttribute('data-fixed-positions');
    const capitalNoun = noun.charAt(0).toUpperCase() + noun.slice(1);
    const positionNoun = fixedPositions ? 'break' : 'position';

    if (!positionsList || !rowTemplate) {
        return;
    }

    positionsList.querySelectorAll(':scope > [data-position][data-spare]').forEach((position) => position.remove());

    positionsList.querySelectorAll(':scope > [data-position]').forEach((position) => {
        const rows = position.querySelector('[data-rows]');
        const spare = rows.querySelector('[data-lineup-row][data-spare]');

        if (rows.querySelectorAll('[data-lineup-row]:not([data-spare])').length > 0) {
            spare?.remove();
        } else {
            spare?.removeAttribute('data-spare');
            spare?.querySelector('select option[value=""]')?.replaceChildren(`Choose a ${noun}`);
        }
    });

    const blankPosition = positionsList.querySelector(':scope > [data-position]')?.cloneNode(true);
    blankPosition?.querySelectorAll('[data-lineup-row]').forEach((row) => row.remove());
    blankPosition?.querySelectorAll('[role="alert"]').forEach((message) => message.remove());

    form.querySelectorAll('[data-row-controls], [data-add-row], [data-remove-position], [data-add-position]').forEach((control) => {
        control.hidden = false;
    });

    const newRow = () => {
        const row = rowTemplate.content.firstElementChild.cloneNode(true);
        row.querySelector('[data-row-controls]').hidden = false;

        return row;
    };

    const refresh = () => {
        const positions = [...positionsList.querySelectorAll(':scope > [data-position]')];

        positions.forEach((position, positionIndex) => {
            const label = position.querySelector('[data-position-label]');
            const removePosition = position.querySelector('[data-remove-position]');

            if (!field && !fixedPositions) {
                label.id = `break-${positionIndex}-label`;
                label.textContent = `Position ${positionIndex + 1}`;
                position.querySelector('[data-position-group]').setAttribute('aria-labelledby', label.id);
            }

            if (removePosition) {
                removePosition.disabled = positions.length === 1;
            }

            const rows = [...position.querySelectorAll('[data-lineup-row]')];
            let seconds = 0;
            let chosen = 0;

            rows.forEach((row, rowIndex) => {
                const select = row.querySelector('[data-row-select]');
                const selectId = field ? `${field}-${rowIndex}` : `break-${positionIndex}-${noun.toLowerCase()}-${rowIndex}`;

                select.name = field ? `${field}[]` : `breaks[${positionIndex}][]`;
                select.id = selectId;
                row.querySelector('[data-row-label]').htmlFor = selectId;
                row.querySelector('[data-row-label]').textContent = field
                    ? `${capitalNoun} ${rowIndex + 1}`
                    : `${capitalNoun} ${rowIndex + 1} in ${positionNoun} ${positionIndex + 1}`;
                row.querySelector('[data-row-number]').textContent = String(rowIndex + 1);
                row.querySelector('[data-move="-1"]').disabled = rowIndex === 0;
                row.querySelector('[data-move="1"]').disabled = rowIndex === rows.length - 1;
                row.querySelector('[data-remove-row]').disabled = rows.length === 1;

                if (select.value !== '') {
                    chosen += 1;
                    seconds += Number.parseFloat(select.selectedOptions[0]?.dataset.duration ?? '0') || 0;
                }
            });

            position.querySelector('[data-position-summary]').textContent =
                `${chosen === 1 ? `1 ${noun}` : `${chosen} ${noun}s`} · ${formatTimecode(seconds)}`;
        });

        if (warning && Number.isFinite(expectedPositions)) {
            warning.hidden = positions.length === expectedPositions;
            warning.querySelector('[data-position-count]').textContent = String(positions.length);
        }
    };

    form.addEventListener('click', (event) => {
        const button = event.target.closest('button[type="button"]');

        if (!button || button.disabled) {
            return;
        }

        const position = button.closest('[data-position]');
        const row = button.closest('[data-lineup-row]');

        if (button.matches('[data-add-row]')) {
            const added = newRow();
            position.querySelector('[data-rows]').append(added);
            refresh();
            added.querySelector('select').focus();
        } else if (button.matches('[data-remove-row]')) {
            const neighbour = row.nextElementSibling ?? row.previousElementSibling;
            row.remove();
            refresh();
            neighbour?.querySelector('select').focus();
        } else if (button.matches('[data-move]')) {
            const target = button.dataset.move === '-1' ? row.previousElementSibling : row.nextElementSibling;

            if (target) {
                button.dataset.move === '-1' ? target.before(row) : target.after(row);
                refresh();
                row.querySelector(`[data-move="${button.dataset.move}"]`).focus();
            }
        } else if (button.matches('[data-remove-position]')) {
            const neighbour = position.nextElementSibling ?? position.previousElementSibling;
            position.remove();
            refresh();
            neighbour?.querySelector('select')?.focus();
        } else if (button.matches('[data-add-position]') && blankPosition) {
            const added = blankPosition.cloneNode(true);
            added.querySelector('[data-rows]').append(newRow());
            added.querySelectorAll('[data-row-controls], [data-add-row], [data-remove-position]').forEach((control) => {
                control.hidden = false;
            });
            positionsList.append(added);
            refresh();
            added.querySelector('select').focus();
        }
    });

    form.addEventListener('change', (event) => {
        if (event.target.matches('[data-row-select]')) {
            refresh();
        }
    });

    refresh();
}
