document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('username')?.closest('form')
    const btn = document.getElementById('loginBtn')
    if (!form || !btn) return

    form.addEventListener('submit', async (e) => {
        if (e.defaultPrevented) return // misal: timbangan belum dipilih
        e.preventDefault()
        if (btn.dataset.busy) return

        const label = btn.textContent
        btn.dataset.busy = '1'
        btn.textContent = 'Memeriksa akun...'

        let info = null
        try {
            const res = await fetch('/login/check-session', {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json' },
                signal: AbortSignal.timeout(8000),
            })
            if (res.ok) info = await res.json()
        } catch {
            // Pengecekan gagal: server tetap memeriksa saat form dikirim
        }

        if (!info?.conflict) return form.submit()

        const detail = [
            `Perangkat: ${info.perangkat} (IP ${info.ip})`,
            info.timbangan ? `Timbangan: ${info.timbangan}` : null,
            `Terakhir aktif: ${info.terakhir}`,
        ].filter(Boolean).join('\n')

        const result = await Swal.fire({
            icon: 'warning',
            title: 'Akun ini sedang dipakai',
            text: `${detail}\n\nJika dilanjutkan, perangkat tersebut akan dikeluarkan.`,
            showCancelButton: true,
            confirmButtonText: 'Keluarkan dan masuk di sini',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#667eea',
            background: '#16162c',
            color: '#fff',
            didOpen: () => { Swal.getHtmlContainer().style.whiteSpace = 'pre-line' },
        })

        if (result.isConfirmed) {
            const force = document.createElement('input')
            force.type = 'hidden'
            force.name = 'force'
            force.value = '1'
            form.appendChild(force)
            form.submit()
        } else {
            delete btn.dataset.busy
            btn.textContent = label
        }
    })
})