import { Head, useForm, usePage } from '@inertiajs/react';
import { Field, btnPrimary, inputCls } from '@/components/domain-ui';

export default function AcceptInvitation() {
    const { token, invitation, auth }: any = usePage().props;
    const form = useForm({ name: '', password: '', password_confirmation: '' });

    if (!invitation?.valid) {
        return (
            <div className="flex min-h-screen items-center justify-center bg-gray-50 px-4">
                <Head title="Invitation" />
                <div className="rounded-2xl border bg-white p-8 text-center shadow-sm">
                    <h1 className="text-xl font-bold">
                        This invitation is invalid or expired
                    </h1>
                    <p className="mt-2 text-sm text-gray-500">
                        Ask the shop owner to send a new invitation.
                    </p>
                </div>
            </div>
        );
    }

    return (
        <div className="flex min-h-screen items-center justify-center bg-gray-50 px-4 py-8">
            <Head title="Accept invitation" />
            <div className="w-full max-w-md rounded-2xl border bg-white p-8 shadow-sm">
                <h1 className="text-2xl font-bold">
                    Join {invitation.shop_name}
                </h1>
                <p className="mt-1 text-sm text-gray-500">
                    You were invited ({invitation.role}) for {invitation.email}.
                </p>
                {auth.user ? (
                    <form
                        className="mt-6"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(`/invitations/${token}`);
                        }}
                    >
                        <button
                            className={`${btnPrimary} w-full justify-center`}
                            disabled={form.processing}
                        >
                            Accept invitation
                        </button>
                    </form>
                ) : (
                    <form
                        className="mt-6 space-y-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(`/invitations/${token}`);
                        }}
                    >
                        <Field label="Your name" error={form.errors.name}>
                            <input
                                required
                                className={inputCls}
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData(
                                        'name',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                        </Field>
                        <Field label="Password" error={form.errors.password}>
                            <input
                                type="password"
                                required
                                className={inputCls}
                                value={form.data.password}
                                onChange={(e) =>
                                    form.setData(
                                        'password',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                        </Field>
                        <Field label="Confirm password">
                            <input
                                type="password"
                                required
                                className={inputCls}
                                value={form.data.password_confirmation}
                                onChange={(e) =>
                                    form.setData(
                                        'password_confirmation',
                                        (
                                            e.target as unknown as {
                                                value: string;
                                            }
                                        ).value,
                                    )
                                }
                            />
                        </Field>
                        <button
                            className={`${btnPrimary} w-full justify-center`}
                            disabled={form.processing}
                        >
                            Create account & join
                        </button>
                    </form>
                )}
            </div>
        </div>
    );
}
