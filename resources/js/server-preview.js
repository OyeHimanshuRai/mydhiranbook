// Transport only: Laravel supplies every business value. A superseded response never reaches the page.
export function createServerPreview({ url, payload, onResult, onState, delay = 250, fetcher = globalThis.fetch }) {
    let timer, controller, revision = 0, disposed = false;
    return {
        schedule() {
            if (disposed) return;
            const current = ++revision;
            clearTimeout(timer);
            controller?.abort();
            onState('loading');
            timer = setTimeout(async () => {
                controller = new AbortController();
                try {
                    const response = await fetcher(url, {
                        method: 'POST', credentials: 'same-origin', signal: controller.signal,
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                        body: JSON.stringify(payload()),
                    });
                    if (!response.ok) throw new Error('Preview unavailable');
                    const result = await response.json();
                    if (disposed || current !== revision) return;
                    onResult(result);
                    onState('ready');
                } catch (error) {
                    if (!disposed && current === revision && error.name !== 'AbortError') onState('failed');
                }
            }, delay);
        },
        destroy() {
            disposed = true;
            ++revision;
            clearTimeout(timer);
            controller?.abort();
        },
    };
}
