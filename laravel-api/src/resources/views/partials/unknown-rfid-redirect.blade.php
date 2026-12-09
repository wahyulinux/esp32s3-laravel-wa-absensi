<script>
(() => {
    const seenScans = new Set();
    let initialized = false;

    const scanKey = entry => entry.id ?? [
        entry.time ?? '',
        entry.rfid_uid ?? '',
        entry.device_id ?? '',
        entry.status ?? '',
    ].join('|');

    window.checkForUnknownRfid = entries => {
        if (!Array.isArray(entries)) return;

        if (!initialized) {
            entries.forEach(entry => seenScans.add(scanKey(entry)));
            initialized = true;
            return;
        }

        const newUnknownScan = entries.find(entry =>
            entry.status === 'tidak_dikenal' && !entry.siswa_id && !seenScans.has(scanKey(entry))
        );

        entries.forEach(entry => seenScans.add(scanKey(entry)));

        if (!newUnknownScan?.rfid_uid) return;

        const target = new URL(@json(route('siswa.create')), window.location.origin);
        target.searchParams.set('rfid_uid', newUnknownScan.rfid_uid);
        window.location.assign(target.toString());
    };

    @auth
    @if(request()->routeIs('dashboard') || request()->routeIs('siswa.index'))
    let checking = false;
    const pollUnknownRfid = async () => {
        if (checking) return;
        checking = true;

        try {
            const response = await fetch(@json(route('rfid-log.feed')), {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
            });

            if (response.ok) {
                window.checkForUnknownRfid(await response.json());
            }
        } catch (error) {
            // Retry on the next poll; the attendance endpoint remains independent.
        } finally {
            checking = false;
        }
    };

    pollUnknownRfid();
    window.setInterval(pollUnknownRfid, 5000);
    @endif
    @endauth
})();
</script>
