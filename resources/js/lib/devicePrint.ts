/**
 * Per-device thermal printer settings + WebUSB / Web Serial transports.
 * Settings persist in localStorage (per browser/device, not per shop).
 * The 'browser' transport is the fallback: it uses window.print() with the
 * receipt page's print CSS instead of raw ESC/POS bytes.
 */

export interface PosDeviceSettings {
    transport: 'browser' | 'webusb' | 'webserial';
    vendorId: string;
    productId: string;
    autoPrint: boolean;
    autoOpenDrawer: boolean;
    printerName: string;
}

const STORAGE_KEY = 'aldidsbuy.pos-device';

export const DEFAULT_DEVICE_SETTINGS: PosDeviceSettings = {
    transport: 'browser',
    vendorId: '',
    productId: '',
    autoPrint: false,
    autoOpenDrawer: true,
    printerName: '',
};

export function loadDeviceSettings(): PosDeviceSettings {
    try {
        const raw = localStorage.getItem(STORAGE_KEY);
        if (!raw) {
            return { ...DEFAULT_DEVICE_SETTINGS };
        }
        return {
            ...DEFAULT_DEVICE_SETTINGS,
            ...(JSON.parse(raw) as Partial<PosDeviceSettings>),
        };
    } catch {
        return { ...DEFAULT_DEVICE_SETTINGS };
    }
}

export function saveDeviceSettings(settings: PosDeviceSettings): void {
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(settings));
    } catch {
        // storage unavailable (private mode) — settings simply won't persist
    }
}

export interface DeviceResult {
    ok: boolean;
    message: string;
}

function parseHex(value: string): number | undefined {
    const n = parseInt(value.replace(/^0x/i, ''), 16);
    return Number.isFinite(n) ? n : undefined;
}

async function printWebUsb(
    bytes: Uint8Array,
    settings: PosDeviceSettings,
): Promise<DeviceResult> {
    const usb = (navigator as any).usb;
    if (!usb) {
        return {
            ok: false,
            message:
                'WebUSB is not supported in this browser (use Chrome/Edge over HTTPS or localhost).',
        };
    }
    const vendorId = parseHex(settings.vendorId);
    let device = (await usb.getDevices()).find(
        (d: any) => !vendorId || d.vendorId === vendorId,
    );
    if (!device) {
        const filters: any[] = [];
        if (vendorId) {
            const filter: any = { vendorId };
            const productId = parseHex(settings.productId);
            if (productId) {
                filter.productId = productId;
            }
            filters.push(filter);
        }
        device = await usb.requestDevice({ filters });
    }
    await device.open();
    try {
        if (!device.configuration) {
            await device.selectConfiguration(1);
        }
        await device.claimInterface(0);
        const iface = device.configuration.interfaces[0];
        const endpoint =
            iface.endpoints.find((e: any) => e.direction === 'out') ||
            iface.endpoints[0];
        if (!endpoint) {
            return {
                ok: false,
                message: 'No output endpoint found on the selected printer.',
            };
        }
        await device.transferOut(endpoint.endpointNumber, bytes);
        return {
            ok: true,
            message: `Printed via WebUSB${device.productName ? ` (${device.productName})` : ''}.`,
        };
    } finally {
        try {
            await device.releaseInterface(0);
            await device.close();
        } catch {
            // already closed
        }
    }
}

async function printWebSerial(bytes: Uint8Array): Promise<DeviceResult> {
    const serial = (navigator as any).serial;
    if (!serial) {
        return {
            ok: false,
            message:
                'Web Serial is not supported in this browser (use Chrome/Edge over HTTPS or localhost).',
        };
    }
    let port = (await serial.getPorts())[0];
    if (!port) {
        port = await serial.requestPort();
    }
    if (!port.isOpen) {
        await port.open({ baudRate: 9600 });
    }
    const writer = port.writable.getWriter();
    try {
        await writer.write(bytes);
        return { ok: true, message: 'Printed via Web Serial.' };
    } finally {
        writer.releaseLock();
    }
}

export async function printBytes(
    bytes: Uint8Array,
    settings: PosDeviceSettings,
): Promise<DeviceResult> {
    try {
        if (settings.transport === 'webusb') {
            return await printWebUsb(bytes, settings);
        }
        if (settings.transport === 'webserial') {
            return await printWebSerial(bytes);
        }
        return {
            ok: false,
            message:
                'Browser print transport selected — use window.print() for the browser receipt.',
        };
    } catch (e: any) {
        return {
            ok: false,
            message: e?.message
                ? String(e.message)
                : 'Printer communication failed.',
        };
    }
}

export async function connectDevice(
    settings: PosDeviceSettings,
): Promise<DeviceResult> {
    if (settings.transport === 'browser') {
        return {
            ok: true,
            message:
                'Browser print fallback selected — no device connection needed.',
        };
    }
    // Reuse the print path with zero bytes? No — just ensure a device is authorised.
    try {
        if (settings.transport === 'webusb') {
            const usb = (navigator as any).usb;
            if (!usb) {
                return {
                    ok: false,
                    message: 'WebUSB is not supported in this browser.',
                };
            }
            const vendorId = parseHex(settings.vendorId);
            const existing = (await usb.getDevices()).find(
                (d: any) => !vendorId || d.vendorId === vendorId,
            );
            if (!existing) {
                await usb.requestDevice({
                    filters: vendorId ? [{ vendorId }] : [],
                });
            }
            return { ok: true, message: 'Printer connected via WebUSB.' };
        }
        const serial = (navigator as any).serial;
        if (!serial) {
            return {
                ok: false,
                message: 'Web Serial is not supported in this browser.',
            };
        }
        if ((await serial.getPorts()).length === 0) {
            await serial.requestPort();
        }
        return { ok: true, message: 'Printer connected via Web Serial.' };
    } catch (e: any) {
        return {
            ok: false,
            message: e?.message
                ? String(e.message)
                : 'Connection cancelled or failed.',
        };
    }
}
