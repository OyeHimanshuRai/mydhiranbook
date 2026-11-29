// The server invalidates this token whenever a draft is submitted or discarded.
// A request from an old page must not recreate the cleared draft.
export function createDraftClient(url, csrf, fetcher = fetch) {
    let generation;
    let loading;
    async function request(method, body) {
        if (!url) throw new Error('Draft endpoint unavailable');
        const response = await fetcher(url, {
            method, credentials: 'same-origin', keepalive: method === 'PUT',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            ...(body ? { body: JSON.stringify(body) } : {}),
        });
        if (!response.ok) {
            const error = new Error('Draft request failed');
            error.status = response.status;
            throw error;
        }
        return response.json();
    }
    const load = () => loading ||= request('GET').then(result => {
        if (typeof result.generation !== 'string' || !result.generation) throw new Error('Missing draft token');
        generation = result.generation;
        return result;
    }).catch(error => {
        loading = null;
        throw error;
    });
    return {
        async read() { return (await load()).draft; },
        async save(fields) {
            await load();
            return request('PUT', { generation, fields });
        },
        async remove() {
            await load();
            const result = await request('DELETE', { generation });
            generation = result.generation;
        },
    };
}
