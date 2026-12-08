const brl = new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
});

/** Centavos -> "R$ 1.234,56" */
export function money(cents: number | null | undefined): string {
    return brl.format((cents ?? 0) / 100);
}

export function percent(value: number | null | undefined, digits = 2): string {
    if (value === null || value === undefined) {
        return '—';
    }

    return `${Number(value).toLocaleString('pt-BR', { minimumFractionDigits: digits, maximumFractionDigits: digits })}%`;
}

/** "2026-11" -> "11/2026" */
export function competenceLabel(ym: string): string {
    const [y, m] = ym.split('-');

    return `${m}/${y}`;
}

export function previousMonth(): string {
    const d = new Date();
    d.setDate(1);
    d.setMonth(d.getMonth() - 1);

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
}
