import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    Card,
    Field,
    PageHeader,
    btnPrimary,
    btnSecondary,
    inputCls,
} from '@/components/domain-ui';
import {
    connectDevice,
    loadDeviceSettings,
    printBytes,
    saveDeviceSettings,
    type PosDeviceSettings,
} from '@/lib/devicePrint';
import { buildDrawerKick, buildTestReceipt } from '@/lib/escpos';

export default function Hardware() {
    const { currentShop } = usePage().props as any;
    const [settings, setSettings] = useState<PosDeviceSettings>(() =>
        loadDeviceSettings(),
    );
    const [status, setStatus] = useState<string>('');

    const update = (patch: Partial<PosDeviceSettings>) =>
        setSettings((s) => ({ ...s, ...patch }));

    const save = () => {
        saveDeviceSettings(settings);
        toast.success('Printer settings saved on this device.');
        setStatus('Settings saved on this device (browser storage).');
    };

    const connect = async () => {
        setStatus('Waiting for device selection…');
        const result = await connectDevice(settings);
        setStatus(result.message);
        if (result.ok) {
            toast.success(result.message);
        } else {
            toast.error(result.message);
        }
    };

    const printTest = async () => {
        saveDeviceSettings(settings);
        if (settings.transport === 'browser') {
            setStatus(
                'Browser fallback: use “Reprint receipt” on a sale page to print via the browser dialog. ESC/POS bytes need WebUSB/Web Serial.',
            );
            return;
        }
        const bytes = buildTestReceipt(
            currentShop?.name || 'AldidsBuy',
            currentShop?.receipt_paper === '58mm' ? 58 : 80,
        );
        const result = await printBytes(bytes, settings);
        setStatus(result.message);
        if (result.ok) {
            toast.success(result.message);
        } else {
            toast.error(result.message);
        }
    };

    const openDrawer = async () => {
        saveDeviceSettings(settings);
        let message = 'Drawer opened.';
        if (settings.transport === 'browser') {
            message =
                'Browser print cannot pulse a cash drawer — connect a thermal printer via WebUSB/Web Serial to kick the drawer. This opening was still logged.';
        } else {
            const result = await printBytes(buildDrawerKick(), settings);
            message = result.message;
            if (!result.ok) {
                toast.error(result.message);
            }
        }
        router.post(
            '/pos/drawer-opened',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setStatus(message);
                    toast.success('Drawer opening logged to the audit trail.');
                },
            },
        );
    };

    return (
        <>
            <Head title="POS printer & drawer" />
            <PageHeader
                title="Printer & cash drawer"
                subtitle="Per-device thermal printing for this till. Settings are stored in this browser only."
            />

            <div className="grid max-w-3xl gap-6">
                <Card className="p-5">
                    <h2 className="font-semibold">Connection</h2>
                    <div className="mt-4 space-y-3">
                        <Field label="Transport">
                            <select
                                className={inputCls}
                                value={settings.transport}
                                onChange={(e) =>
                                    update({
                                        transport: e.target.value as any,
                                    })
                                }
                            >
                                <option value="browser">
                                    Browser print (fallback, no ESC/POS)
                                </option>
                                <option value="webusb">
                                    WebUSB thermal printer
                                </option>
                                <option value="webserial">
                                    Web Serial thermal printer
                                </option>
                            </select>
                        </Field>
                        {settings.transport === 'webusb' && (
                            <div className="grid grid-cols-2 gap-3">
                                <Field label="Vendor ID (hex, optional)">
                                    <input
                                        className={inputCls}
                                        placeholder="e.g. 0416"
                                        value={settings.vendorId}
                                        onChange={(e) =>
                                            update({ vendorId: e.target.value })
                                        }
                                    />
                                </Field>
                                <Field label="Product ID (hex, optional)">
                                    <input
                                        className={inputCls}
                                        placeholder="e.g. 5011"
                                        value={settings.productId}
                                        onChange={(e) =>
                                            update({
                                                productId: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            </div>
                        )}
                        <Field label="Printer name (note for this device)">
                            <input
                                className={inputCls}
                                placeholder="e.g. Counter 1 – XPrinter"
                                value={settings.printerName}
                                onChange={(e) =>
                                    update({ printerName: e.target.value })
                                }
                            />
                        </Field>
                        <div className="flex flex-wrap gap-5">
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={settings.autoPrint}
                                    onChange={(e) =>
                                        update({
                                            autoPrint: e.target.checked,
                                        })
                                    }
                                />
                                Auto-print receipt after checkout
                            </label>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={settings.autoOpenDrawer}
                                    onChange={(e) =>
                                        update({
                                            autoOpenDrawer: e.target.checked,
                                        })
                                    }
                                />
                                Open drawer on cash payments
                            </label>
                        </div>
                        <div className="flex flex-wrap gap-2 pt-1">
                            <button className={btnPrimary} onClick={save}>
                                Save settings
                            </button>
                            <button className={btnSecondary} onClick={connect}>
                                Connect printer
                            </button>
                        </div>
                        {status && (
                            <p className="text-sm text-gray-600">{status}</p>
                        )}
                    </div>
                </Card>

                <Card className="p-5">
                    <h2 className="font-semibold">Hardware test</h2>
                    <p className="mt-1 text-sm text-gray-500">
                        Send a test receipt and pulse the cash drawer (RJ11)
                        through the connected printer. Every manual drawer
                        opening is written to the audit log as a “no sale”
                        event.
                    </p>
                    <div className="mt-4 flex flex-wrap gap-2">
                        <button className={btnPrimary} onClick={printTest}>
                            Print test receipt
                        </button>
                        <button className={btnSecondary} onClick={openDrawer}>
                            Open drawer (logged)
                        </button>
                    </div>
                </Card>
            </div>
        </>
    );
}
