/**
 * Minimal ESC/POS encoder for thermal receipt printers (58mm / 80mm).
 * Produces the raw byte stream sent to the printer over WebUSB/Web Serial.
 * Cash-drawer kick: ESC p 0 25 250 (via the printer's RJ11 drawer port).
 */

export interface ThermalItem {
    name: string;
    quantity: number;
    lineTotal: number;
}

export interface ThermalReceiptData {
    shopName: string;
    address?: string | null;
    phone?: string | null;
    header?: string | null;
    footer?: string | null;
    invoiceNo?: string | null;
    dateLabel: string;
    items: ThermalItem[];
    subtotal?: number;
    discount?: number;
    tax?: number;
    total: number;
    paid?: number;
    due?: number;
    payments: Array<{ method: string; amount: number }>;
    currencyCode?: string;
    paperMm?: number;
}

const ESC = 27;
const GS = 29;

function sanitize(text: string): string {
    return text
        .replace(/₦/g, 'NGN ')
        .replace(/[—–]/g, '-')
        .replace(/×/g, 'x')
        .normalize('NFKD')
        .replace(/[^\x20-\x7E]/g, '');
}

function wrap(text: string, width: number): string[] {
    const words = sanitize(text).split(/\s+/).filter(Boolean);
    const lines: string[] = [];
    let line = '';
    for (const word of words) {
        if ((line + ' ' + word).trim().length > width) {
            if (line) {
                lines.push(line);
            }
            line = word.slice(0, width);
        } else {
            line = line ? `${line} ${word}` : word;
        }
    }
    if (line) {
        lines.push(line);
    }
    return lines.length ? lines : [''];
}

export function buildDrawerKick(): Uint8Array {
    return new Uint8Array([ESC, 112, 0, 25, 250]);
}

export function buildReceiptBytes(
    data: ThermalReceiptData,
    options: { openDrawer?: boolean } = {},
): Uint8Array {
    const cols = data.paperMm === 58 ? 32 : 48;
    const code = data.currencyCode || 'NGN';
    const money = (minor: number) =>
        `${code} ${((minor || 0) / 100).toFixed(2)}`;
    const bytes: number[] = [];
    const enc = new TextEncoder();
    const push = (s: string) => bytes.push(...enc.encode(s));
    const cmd = (...b: number[]) => bytes.push(...b);
    const row = (left: string, right: string) => {
        const l = sanitize(left);
        const r = sanitize(right);
        const gap = Math.max(1, cols - l.length - r.length);
        push(
            l.slice(0, Math.max(0, cols - r.length - 1)) +
                ' '.repeat(gap) +
                r +
                '\n',
        );
    };
    const line = (ch = '-') => push(ch.repeat(cols) + '\n');
    const center = (s: string) => {
        for (const part of wrap(s, cols)) {
            push(part + '\n');
        }
    };

    cmd(ESC, 64); // ESC @ initialize
    cmd(ESC, 97, 1); // align center
    cmd(ESC, 69, 1); // bold on
    center(data.shopName);
    cmd(ESC, 69, 0); // bold off
    if (data.address) center(data.address);
    if (data.phone) center(data.phone);
    if (data.header) center(data.header);
    line();
    cmd(ESC, 97, 0); // align left
    row(data.invoiceNo || 'RECEIPT', data.dateLabel);
    line();
    for (const item of data.items) {
        for (const part of wrap(item.name, cols)) {
            push(part + '\n');
        }
        row(`  ${item.quantity} x`, money(item.lineTotal));
    }
    line();
    if (data.subtotal !== undefined) row('Subtotal', money(data.subtotal));
    if (data.discount) row('Discount', `-${money(data.discount)}`);
    if (data.tax) row('Tax', money(data.tax));
    cmd(ESC, 69, 1);
    row('TOTAL', money(data.total));
    cmd(ESC, 69, 0);
    if (data.paid !== undefined) row('Paid', money(data.paid));
    if (data.due && data.due > 0) row('BALANCE DUE', money(data.due));
    for (const p of data.payments || []) {
        row(`Paid (${sanitize(p.method)})`, money(p.amount));
    }
    line();
    cmd(ESC, 97, 1);
    if (data.footer) center(data.footer);
    push('\n\n\n');
    cmd(GS, 86, 66, 0); // cut paper

    if (options.openDrawer) {
        bytes.push(...buildDrawerKick());
    }

    return new Uint8Array(bytes);
}

export function buildTestReceipt(
    shopName: string,
    paperMm?: number,
): Uint8Array {
    return buildReceiptBytes(
        {
            shopName,
            header: 'Printer test receipt',
            invoiceNo: 'TEST-0001',
            dateLabel: new Date().toLocaleString(),
            items: [
                { name: 'Test item one', quantity: 2, lineTotal: 30000 },
                { name: 'Test item two', quantity: 1, lineTotal: 15000 },
            ],
            subtotal: 45000,
            tax: 3140,
            total: 45000,
            paid: 45000,
            due: 0,
            payments: [{ method: 'cash', amount: 45000 }],
            footer: 'If you can read this, your printer works.',
            paperMm,
        },
        { openDrawer: false },
    );
}
