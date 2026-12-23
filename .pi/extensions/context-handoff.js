const alertType = 'context-handoff';
const thresholds = [70, 85];

export default function (pi) {
    pi.on('turn_end', (event, ctx) => {
        const percent = ctx.getContextUsage()?.percent;
        if (!Number.isFinite(percent) || percent < thresholds[0]) return;

        const pending = new Set(thresholds.filter(level => percent >= level));
        const branch = ctx.sessionManager.getBranch();
        // Persisted messages follow the active branch across reloads and resumes.
        // A failed compaction leaves no compaction entry, so it cannot rearm alerts.
        for (let i = branch.length - 1; i >= 0 && pending.size; i--) {
            const entry = branch[i];
            if (entry.type === 'compaction') break;
            if (entry.type !== 'custom_message' || entry.customType !== alertType) continue;
            if (!Array.isArray(entry.details?.thresholds)) continue;
            for (const level of entry.details.thresholds) pending.delete(level);
        }
        if (!pending.size) return;

        const reached = [...pending];
        const levels = reached.map(level => `${level}%`).join(' and ');
        const action = pending.has(85) ? 'Prioritize' : 'Evaluate';
        const content = `Estimated context usage: ${percent.toFixed(2)}% (reached ${levels}). `
            + `${action} session handoff at the next safe checkpoint per docs/workflow/product-workflow.md. `
            + 'Do not interrupt active work or block compaction. This alert does not authorize a transfer.';
        if (ctx.hasUI) ctx.ui.notify(content, 'warning');

        // Leave Pi's continuation decision unchanged. Delivery waits for a natural request.
        return {
            entries: [...event.entries, {
                type: 'custom_message',
                customType: alertType,
                content,
                display: false,
                details: { thresholds: reached },
            }],
        };
    });
}
