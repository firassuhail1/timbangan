// Muat SEBELUM order.js
(() => {
    const originalFetch = window.fetch.bind(window)
    let shown = false

    window.fetch = async (url, options = {}) => {
        // Request ke server sendiri minta JSON, supaya sesi habis jadi 401, bukan halaman HTML
        if (typeof url === 'string' && url.startsWith('/')) {
            const headers = new Headers(options.headers || {})
            if (!headers.has('Accept')) headers.set('Accept', 'application/json')
            options = { ...options, headers }
        }

        const res = await originalFetch(url, options)

        if (res.status === 401 && !shown) {
            shown = true
            const data = await res.clone().json().catch(() => ({}))
            const replaced = data.code === 'session_replaced'
            if (typeof stopListening === 'function') stopListening()

            Swal.fire({
                icon: 'warning',
                title: replaced ? 'Akun login di perangkat lain' : 'Sesi Anda sudah berakhir',
                text: replaced
                    ? 'Sesi di perangkat ini diakhiri. Data yang belum disimpan perlu diisi ulang setelah login.'
                    : 'Silakan login kembali untuk melanjutkan.',
                target: document.querySelector('.modal.show') || document.body,
                allowOutsideClick: false,
                allowEscapeKey: false,
                confirmButtonText: 'Ke halaman login',
            }).then(() => { window.location.href = '/' })
        }

        return res
    }
})()