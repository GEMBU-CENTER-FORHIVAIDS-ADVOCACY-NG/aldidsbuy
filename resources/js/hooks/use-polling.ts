import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Poll a JSON status endpoint from React while queued work is in flight.
 *
 * - Pass `enabled: false` (or a null `url`) to pause entirely.
 * - `stopWhen(data)` returning true stops polling (terminal statuses).
 * - Polling pauses while the tab is hidden and backs off after errors.
 * - `refetch()` fetches immediately (e.g. after a user action).
 *
 * This is the single polling primitive for every queue in the app:
 * product imports, customer messages/receipts/reminders, and the
 * queue monitor page.
 */
export function usePolling<T>({
    url,
    enabled = true,
    intervalMs = 3000,
    stopWhen,
    onData,
}: {
    url: string | null;
    enabled?: boolean;
    intervalMs?: number;
    stopWhen?: (data: T) => boolean;
    onData?: (data: T) => void;
}) {
    const [data, setData] = useState<T | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [stoppedUrl, setStoppedUrl] = useState<string | null>(null);
    const [lastCheckedAt, setLastCheckedAt] = useState<string | null>(null);
    const stopWhenRef = useRef(stopWhen);
    const onDataRef = useRef(onData);

    useEffect(() => {
        stopWhenRef.current = stopWhen;
        onDataRef.current = onData;
    });

    const fetchOnce = useCallback(async (target: string): Promise<T | null> => {
        const res = await fetch(target, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!res.ok) {
            throw new Error(`Status check failed (${res.status})`);
        }
        return (await res.json()) as T;
    }, []);

    const refetch = useCallback(async () => {
        if (!url) {
            return;
        }
        try {
            const json = await fetchOnce(url);
            if (json !== null) {
                setData(json);
                setError(null);
                setLastCheckedAt(new Date().toISOString());
                onDataRef.current?.(json);
            }
        } catch (e) {
            setError(e instanceof Error ? e.message : 'Status check failed');
        }
    }, [url, fetchOnce]);

    useEffect(() => {
        if (!enabled || !url) {
            return;
        }

        let cancelled = false;
        let timer: ReturnType<typeof setTimeout> | undefined;
        let failures = 0;

        const tick = async () => {
            if (cancelled) {
                return;
            }
            if (typeof document !== 'undefined' && document.hidden) {
                timer = setTimeout(tick, intervalMs);
                return;
            }
            try {
                const json = await fetchOnce(url);
                if (cancelled || json === null) {
                    return;
                }
                failures = 0;
                setData(json);
                setError(null);
                setLastCheckedAt(new Date().toISOString());
                onDataRef.current?.(json);
                if (stopWhenRef.current?.(json)) {
                    setStoppedUrl(url);
                    return;
                }
            } catch (e) {
                failures += 1;
                if (!cancelled) {
                    setError(
                        e instanceof Error ? e.message : 'Status check failed',
                    );
                }
            }
            if (!cancelled) {
                // Back off gently on repeated failures (max ~15s).
                const delay = Math.min(
                    intervalMs * 2 ** Math.min(failures, 3),
                    15000,
                );
                timer = setTimeout(tick, failures ? delay : intervalMs);
            }
        };

        timer = setTimeout(tick, intervalMs);

        return () => {
            cancelled = true;
            if (timer) {
                clearTimeout(timer);
            }
        };
    }, [url, enabled, intervalMs, fetchOnce]);

    const polling = enabled && !!url && stoppedUrl !== url;

    return { data, error, polling, lastCheckedAt, refetch };
}

/** Terminal message statuses — polling stops once a queued message reaches one. */
export const MESSAGE_TERMINAL_STATUSES = ['sent', 'failed', 'skipped'];

export function isTerminalMessageStatus(status?: string | null): boolean {
    return !!status && MESSAGE_TERMINAL_STATUSES.includes(status);
}
