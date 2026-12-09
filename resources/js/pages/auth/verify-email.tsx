import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';

export default function VerifyEmail({ status }: { status?: string }) {
    const { auth } = usePage().props as any;
    const form = useForm({ code: '' });
    const [secondsLeft, setSecondsLeft] = useState(60);

    useEffect(() => {
        if (secondsLeft <= 0) {
            return;
        }
        const timer = setTimeout(() => setSecondsLeft((s) => s - 1), 1000);
        return () => clearTimeout(timer);
    }, [secondsLeft]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/email/verify-otp');
    };

    const resend = () => {
        router.post(
            '/email/resend-otp',
            {},
            {
                preserveScroll: true,
                onSuccess: () => setSecondsLeft(60),
            },
        );
    };

    return (
        <>
            <Head title="Email verification" />

            {status === 'verification-code-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    A new verification code has been sent to the email address
                    you provided during registration.
                </div>
            )}

            <form onSubmit={submit} className="space-y-6 text-center">
                <div className="grid gap-2">
                    <Label htmlFor="code">
                        Enter the 6-digit code we emailed to {auth?.user?.email}
                    </Label>
                    <Input
                        id="code"
                        name="code"
                        type="text"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        autoFocus
                        maxLength={6}
                        pattern="[0-9]*"
                        placeholder="000000"
                        className="text-center font-mono text-2xl tracking-[0.4em]"
                        value={form.data.code}
                        onChange={(e) =>
                            form.setData(
                                'code',
                                e.target.value.replace(/\D/g, ''),
                            )
                        }
                    />
                    <InputError message={form.errors.code} />
                </div>

                <Button
                    type="submit"
                    disabled={form.processing || form.data.code.length !== 6}
                    className="w-full"
                >
                    {form.processing && <Spinner />}
                    Verify email address
                </Button>

                <div className="text-center text-sm">
                    Didn&apos;t receive a code?{' '}
                    <button
                        type="button"
                        onClick={resend}
                        disabled={secondsLeft > 0}
                        className="font-medium text-[var(--theme-brass-hover)] hover:underline disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Resend code
                        {secondsLeft > 0 && ` (${secondsLeft}s)`}
                    </button>
                </div>

                <TextLink href={logout()} className="mx-auto block text-sm">
                    Log out
                </TextLink>
            </form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Email verification',
    description:
        'Enter the 6-digit code we just emailed to you to verify your email address.',
};
