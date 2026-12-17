// Keep the original localStorage keys so an upgrade also delivers older queues.
export function createOutbox({ storage, apiRequest, within24h, queues, showToast, setStatus }) {
    const banner = document.querySelector('[data-outbox]');
    const inFlight = new Map();
    const cooldown = new Map();
    const statuses = new Map();
    const entries = (queue) => storage.read(queue.key).filter(item => item?.id && within24h(item));

    function render() {
        const count = queues.reduce((sum, queue) => sum + entries(queue).length, 0);
        if (!banner) return count;
        banner.hidden = !count;
        banner.textContent = count
            ? `${count} ${count === 1 ? 'envio pendente' : 'envios pendentes'}. ` +
              'Voltaremos a tentar com esta página aberta e ligada à internet, durante 24 horas.'
            : '';
        return count;
    }

    function remove(queue, item) {
        // Read again after the network round trip to preserve later additions.
        storage.write(queue.key, entries(queue).filter(other => other.id !== item.id));
    }

    async function deliver(queue, item, stored) {
        if (!within24h(item)) return 'expired';
        if (!navigator.onLine || cooldown.get(queue.path) > Date.now()) return 'waiting';
        const { id, createdAt, pending, ...data } = item;
        let result;
        try {
            result = await apiRequest(queue.path, {
                method: 'POST',
                body: JSON.stringify({ ...data, type: queue.type, client_id: id, created_ms: createdAt }),
            });
            if (!result?.id) return 'waiting';
        } catch (error) {
            if (error.status === 422) {
                if (stored) remove(queue, item);
                return 'invalid';
            }
            if (error.status === 429) {
                cooldown.set(queue.path, Date.now() + (error.retryAfter || 60) * 1000);
            }
            return 'waiting';
        }
        if (stored) remove(queue, item);
        queue.cache(result);
        return 'sent';
    }

    function send(queue, item, stored = true) {
        if (!inFlight.has(item.id)) {
            const promise = deliver(queue, item, stored).finally(() => inFlight.delete(item.id));
            inFlight.set(item.id, promise);
        }
        return inFlight.get(item.id);
    }

    async function submit(key, item, status, label) {
        const queue = queues.find(entry => entry.key === key);
        const stored = storage.write(key, [{ ...item, pending: true }, ...entries(queue)]);
        const outcome = await send(queue, item, stored);
        render();
        if (outcome === 'sent') {
            setStatus(status, label + ' publicado com sucesso.', 'success');
            showToast(label + ' publicado. Obrigado por ajudar.');
        } else if (outcome === 'invalid' || outcome === 'expired') {
            setStatus(status, 'Não foi possível publicar. Verifique os dados e a hora do dispositivo.', 'error');
            return false;
        } else if (!stored) {
            setStatus(status, 'Não foi possível enviar nem guardar. Mantenha esta página aberta e volte a tentar com ligação.', 'error');
            return false;
        } else {
            statuses.set(status, item.id);
            setStatus(status, label + ' guardado neste dispositivo. Envio pendente.', 'warning');
        }
        return true;
    }

    function finish(id, message, sent = false) {
        for (const [status, pendingId] of statuses) {
            if (pendingId !== id) continue;
            if (status?.classList.contains('is-warning')) setStatus(status, message, sent ? 'success' : 'error');
            statuses.delete(status);
        }
    }

    async function flush() {
        let changed = false;
        for (const queue of queues) {
            const pending = storage.read(queue.key);
            const valid = entries(queue);
            if (valid.length < pending.length) {
                storage.write(queue.key, valid);
                const message = 'Um envio com mais de 24 horas expirou sem ser publicado.';
                showToast(message, 'warning');
                for (const item of pending) {
                    if (item?.id && !within24h(item)) finish(item.id, message);
                }
                changed = true;
            }
            for (const item of valid.reverse()) {
                if (inFlight.has(item.id)) continue;
                const outcome = await send(queue, item);
                if (outcome === 'waiting') break;
                changed = true;
                const sent = outcome === 'sent';
                const message = sent ? 'Envio pendente publicado.' : 'Um envio não foi aceite. Verifique os dados e a hora do dispositivo.';
                showToast(message, sent ? 'success' : 'warning');
                finish(item.id, message, sent);
            }
        }
        render();
        return changed;
    }

    let syncing;
    function sync() {
        syncing ??= flush().finally(() => { syncing = null; });
        return syncing;
    }

    return { submit, sync, render };
}
