// Dates and times on the hub are in the zone saved with the account. While the account has none, the page carries
// <meta name="hop-timezone-save">: the browser's zone is sent there once, and a form with times names and sends that
// zone at once ([data-browser-zone]: a field gets the name, a line gets its sentence with {zone} filled in).
export function browserZone() {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone || null;
    } catch {
        return null;
    }
}

// "Asia/Jakarta (UTC+07:00)", as the server writes it.
export function zoneLabel(zone, at = new Date()) {
    const part = new Intl.DateTimeFormat('en', { timeZone: zone, timeZoneName: 'longOffset' }).formatToParts(at).find((p) => p.type === 'timeZoneName');
    const offset = (part?.value || 'GMT').replace('GMT', '');

    return `${zone.replaceAll('_', ' ')} (UTC${offset || '+00:00'})`;
}

export default function installTimeZone() {
    const url = document.querySelector('meta[name="hop-timezone-save"]')?.content;
    const zone = url && browserZone();
    if (!zone) return;
    document.querySelectorAll('[data-browser-zone]').forEach((el) => {
        if (el.tagName === 'INPUT') el.value = zone;
        else el.firstChild.textContent = `${el.dataset.browserZone.replace('{zone}', zoneLabel(zone))} `;
    });
    fetch(url, {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
        body: JSON.stringify({ timezone: zone, detected: true }),
    }).catch(() => {});
}
