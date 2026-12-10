// Show a short review when a manager changes several counts at once.
export function initMachineStockForm() {
    const form = document.querySelector('[data-stock-entry-form]');
    if (!form) return;

    form.addEventListener('submit', (event) => {
        const changed = [...form.querySelectorAll('[data-stock-count]')]
            .filter((input) => input.value !== '');
        if (changed.length < 2) return;

        const preview = changed.map((input) =>
            `${input.dataset.product}: ${input.dataset.current} → ${input.value}`
        ).join('\n');
        if (!window.confirm(`Review ${changed.length} stock counts before saving:\n\n${preview}`)) {
            event.preventDefault();
        }
    });
}
