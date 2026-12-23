// public/auth/js/offline.js  (muat SEBELUM order.js)

// ===== Nilai awal; operator bisa mengubahnya lewat tombol Pengaturan =====
const BAWAAN = { pull: 240, kirim: 60, belakang: 2, depan: 3, dari: '', sampai: '' }
const BATAS = { pull: [15, 1440], kirim: [1, 60], belakang: [1, 12], depan: [1, 12] }
const atur = () => {
    try { return { ...BAWAAN, ...JSON.parse(localStorage.getItem('atur_offline')) } }
    catch { return { ...BAWAAN } }
}

const Offline = (() => {
    const db = new Promise((ok, no) => {
        const r = indexedDB.open('timbangan', 1)
        r.onupgradeneeded = () => {
            r.result.createObjectStore('antrean', { keyPath: 'uuid' })
            r.result.createObjectStore('kv')
        }
        r.onsuccess = () => ok(r.result)
        r.onerror = () => no(r.error)
    })

    async function run(store, mode, fn) {
        const tx = (await db).transaction(store, mode)
        const req = fn(tx.objectStore(store))
        return new Promise((ok, no) => {
            tx.oncomplete = () => ok(req.result)
            tx.onabort = () => no(tx.error)
        })
    }
    const kvGet = (k) => run('kv', 'readonly', s => s.get(k))
    const kvSet = (k, v) => run('kv', 'readwrite', s => s.put(v, k))
    const put = (v) => run('antrean', 'readwrite', s => s.put(v))
    const del = (k) => run('antrean', 'readwrite', s => s.delete(k))
    const semua = async () => (await run('antrean', 'readonly', s => s.getAll()))
        .filter(i => i.user_id === window.APP.userId)
        .sort((a, b) => a.dibuat - b.dibuat)

    // ---------- GET dengan cadangan lokal ----------
    async function getJSON(url, { cacheDulu = false, timeout = 2500 } = {}) {
        const lama = await kvGet(url)
        if (cacheDulu && lama) return lama
        try {
            const res = await fetch(url, { signal: AbortSignal.timeout(timeout) })
            if (!res.ok) throw new Error('HTTP ' + res.status)
            const baru = { json: await res.json(), at: Date.now() }
            if (baru.json.success || baru.json.status === 'success') await kvSet(url, baru)
            return baru
        } catch (e) {
            if (lama) return lama
            throw e
        }
    }

    // ---------- PULL data order ----------
    const garapanKey = () => 'garapan:' + window.APP.userId
    const garapan = async () => (await kvGet(garapanKey())) || {}

    // Penanda saja, bukan booking: operator lain tetap bisa membuka order yang sama
    async function tandai(item) {
        const g = await garapan()
        g[getOrderCode(item)] = { ...item, _garapan: false, _selesai: false }
        await kvSet(garapanKey(), g)
    }

    const sama = (i, st) => String(getOrderCode(i)) === st.order_code ||
        (String(i.KJ) === st.order_code && String(i.ColorDescription || '') === String(st.color || ''))

    async function pullStatus() {
        const res = await fetch('/user/order/status', { signal: AbortSignal.timeout(20000) })
        const json = await res.json()
        if (!json.success) return
        await kvSet('selesai', json.selesai)
    }

    let menarik = false
    async function pull(paksa = false) {
        if (menarik) return false
        const cfg = atur()
        const last = await kvGet('orders')
        if (!paksa && last && Date.now() - last.at < cfg.pull * 60000) return false
        menarik = true
        const tgl = (bulan) => {
            const d = new Date()
            d.setMonth(d.getMonth() + bulan)
            return d.toISOString().split('T')[0]
        }
        try {
            await pullStatus()
            let page = 1, akhir = 1, data = []
            do {
                const p = new URLSearchParams({
                    per_page: 9999, page,
                    start_date: cfg.dari || tgl(-cfg.belakang), end_date: cfg.sampai || tgl(cfg.depan)
                })
                const res = await fetch('/api/ordersheet?' + p, { signal: AbortSignal.timeout(90000) })
                const json = await res.json()
                if (!json.success) return false
                data = data.concat(json.data.map(({ ActualFOB, ...i }) => i))
                akhir = json.last_page
            } while (++page <= akhir)
            const selesai = (await kvGet('selesai')) || []
            data = data.filter(i => !selesai.some(st => sama(i, st)))
            await kvSet('orders', { data, at: Date.now() })
            return true
        } catch (e) {
            console.warn('Pull gagal, pakai data lama', e)
            return false
        } finally {
            menarik = false
        }
    }

    // Beri penanda, lalu urutkan: garapan saya, belum penuh, selesai
    async function tandaiHasil(items) {
        const g = await garapan(), selesai = (await kvGet('selesai')) || []
        const nilai = (i) => i._garapan ? 0 : i._selesai ? 2 : 1
        return items.map(i => ({
            ...i,
            _garapan: !!g[getOrderCode(i)],
            _selesai: selesai.some(st => sama(i, st))
        })).sort((a, b) => nilai(a) - nilai(b))
    }

    const gabung = (a, b) => [...new Map([...a, ...b].map(i => [String(i.id), i])).values()]

    // Kata dipisah titik koma; semua harus cocok. Null = belum ada data lokal
    async function cari(keyword) {
        const o = await kvGet('orders')
        const semuaLokal = gabung(o?.data || [], Object.values(await garapan()))
        if (!semuaLokal.length) return null
        const terms = String(keyword || '').toLowerCase().split(';').map(s => s.trim()).filter(Boolean)
        return tandaiHasil(semuaLokal.filter(i => {
            const teks = [i.id, i.KJ, i.ProductCode, i.ColorDescription, i.ProductName,
                i.PurchaseOrderNumber, i.Buyer, i.FinalDestination].join(' ').toLowerCase()
            return terms.every(t => teks.includes(t) || String(i.Qty) === t)
        }))
    }

    // Pencarian ke server tanpa batas tanggal, supaya data lama tetap ketemu
    async function cariServer(keyword) {
        const p = new URLSearchParams({ per_page: 200, page: 1, search: keyword })
        const res = await fetch('/api/ordersheet?' + p, { signal: AbortSignal.timeout(20000) })
        const json = await res.json()
        if (!json.success) throw new Error(json.message)
        return tandaiHasil(json.data)
    }

    // ---------- ANTREAN ----------
    const uuid = () => Array.from(crypto.getRandomValues(new Uint8Array(16)),
        b => b.toString(16).padStart(2, '0')).join('')

    const kunci = (d) => [d.Order_code, d.checking_ke,
        d.Tipe_Asal === 'sewing' ? d.Line : d.Subcon].map(v => String(v ?? '').trim()).join('|')

    async function dobel(data) {
        const box = String(data.no_box || '').trim()
        if (!box || /^[-–—_.\s]+$/.test(box)) return false
        return (await semua()).some(i => i.uuid !== data.uuid &&
            kunci(i.data) === kunci(data) && String(i.data.no_box).trim() === box)
    }

    // Jumlah karton di tablet yang belum ikut terhitung dalam angka server
    async function belumTerhitung(data, sejak) {
        return (await semua()).filter(i => kunci(i.data) === kunci(data) &&
            i.status !== 'gagal' && (i.status !== 'terkirim' || i.terkirimPada > sejak)).length
    }

    async function simpan(data) {
        delete data._token
        const item = { uuid: uuid(), user_id: window.APP.userId, dibuat: Date.now(), status: 'menunggu', data }
        await put(item)
        // Ingat isian terakhir supaya terisi otomatis walau server lambat
        await kvSet('/user/order/get-defaults?' + new URLSearchParams({ order_code: data.Order_code }), {
            at: Date.now(),
            json: {
                success: true, found: true, tipe_asal: data.Tipe_Asal, line: data.Line, subcon: data.Subcon,
                moc: data.PCS, carton_weight_std: data.Carton_weight_std, pcs_weight_std: data.Pcs_weight_std,
                rasio_min: data.rasio_batas_beban_min, rasio_max: data.rasio_batas_beban_max
            }
        })
        badge()
        kirim()
    }

    // ---------- SYNC ----------
    let sibuk = false, perluLogin = false
    async function kirim() {
        if (sibuk) return
        sibuk = true
        try {
            for (const item of await semua()) {
                if (item.status !== 'menunggu') continue
                const res = await fetch('/user/order/sync', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json', 'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({
                        ...item.data, uuid: item.uuid,
                        umur_detik: Math.round((Date.now() - item.dibuat) / 1000)
                    }),
                    signal: AbortSignal.timeout(20000)
                })
                perluLogin = res.status === 401 || res.status === 419
                if (perluLogin) break
                const json = await res.json().catch(() => ({}))
                if (res.ok && json.success) {
                    await put({ ...item, status: 'terkirim', terkirimPada: Date.now(), pesan: '' })
                } else if ([400, 422].includes(res.status) ||
                    (res.status === 409 && !/sedang diproses/i.test(json.message))) {
                    await put({ ...item, status: 'gagal', pesan: json.message || 'Ditolak server' })
                } else {
                    await put({ ...item, pesan: json.message || 'Server ' + res.status })
                }
                badge()
            }
        } catch (e) {
            // lambat / tidak terjangkau: dicoba lagi pada putaran berikutnya
        } finally {
            sibuk = false
            badge()
        }
    }

    async function badge() {
        const list = await semua()
        const tunggu = list.filter(i => i.status === 'menunggu').length
        const gagal = list.filter(i => i.status === 'gagal').length
        const b = document.getElementById('btnAntrean')
        if (!b) return
        b.textContent = perluLogin ? `Login ulang! (${tunggu} menunggu)` : `Antrean: ${tunggu} | Gagal: ${gagal}`
        b.className = 'btn ' + (gagal || perluLogin ? 'btn-danger' : tunggu ? 'btn-warning' : 'btn-outline-success')
    }

    // ---------- DAFTAR ANTREAN ----------
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => `&#${c.charCodeAt(0)};`)

    async function daftar() {
        const list = (await semua()).reverse()
        const baris = list.map(i => `<tr>
            <td>${esc(i.data.KJ || i.data.Order_code)}<br>Box ${esc(i.data.no_box || '-')}</td>
            <td>${esc(i.data.berat)} kg<br>${new Date(i.dibuat).toLocaleString('id-ID')}</td>
            <td>${esc(i.status)}<br><small>${esc(i.pesan)}</small></td>
            <td>${i.status === 'terkirim' ? '' : `
                <button class="btn btn-sm btn-primary" data-aksi="perbaiki" data-id="${i.uuid}">Perbaiki</button>
                <button class="btn btn-sm btn-danger" data-aksi="hapus" data-id="${i.uuid}">Hapus</button>`}</td>
        </tr>`).join('')

        await Swal.fire({
            title: 'Daftar Pending', width: '100%', confirmButtonText: 'Tutup',
            showCancelButton: true, cancelButtonText: 'Tarik data sekarang',
            footer: '<button class="btn btn-primary" id="btnSinkron">Sinkronkan sekarang</button>',
            showDenyButton: true, denyButtonText: 'Bersihkan yang terkirim',
            html: `<table class="table table-sm" style="font-size:12px">${baris || '<tr><td>Kosong</td></tr>'}</table>`,
            didOpen: () => {
                Swal.getHtmlContainer().addEventListener('click', (e) => {
                    const b = e.target.closest('[data-aksi]')
                    if (b) aksi(b.dataset.aksi, b.dataset.id)
                })
                document.getElementById('btnSinkron').onclick = async () => { await kirim(); daftar() }
            }
        }).then(async r => {
            if (r.dismiss === Swal.DismissReason.cancel) {
                const ok = await pull(true)
                Swal.fire(ok ? 'Data diperbarui' : 'Gagal menarik data, pakai data lama', '', ok ? 'success' : 'warning')
            }
            if (r.isDenied) for (const i of await semua()) if (i.status === 'terkirim') await del(i.uuid)
        })
        badge()
    }

    async function aksi(jenis, id) {
        const item = (await semua()).find(i => i.uuid === id)
        if (!item) return
        const d = item.data
        if (jenis === 'hapus') {
            const r = await Swal.fire({
                icon: 'warning', title: 'Hapus data timbang ini?', showCancelButton: true,
                text: `Box ${d.no_box || '-'}, ${d.berat} kg. Karton harus ditimbang ulang.`
            })
            if (r.isConfirmed) await del(id)
            return daftar()
        }
        const asal = d.Tipe_Asal === 'sewing' ? 'Line' : 'Subcon'
        const field = { no_box: 'No. Carton', [asal]: asal, checking_ke: 'Checking ke', rasio_batas_beban_min: 'Batas Min', rasio_batas_beban_max: 'Batas Max' }
        const r = await Swal.fire({
            title: `Perbaiki (${esc(d.berat)} kg)`, showCancelButton: true, confirmButtonText: 'Kirim ulang',
            html: Object.entries(field).map(([k, l]) =>
                `<label>${l}</label><input id="fx_${k}" class="swal2-input" value="${esc(d[k])}">`).join(''),
            preConfirm: () => Object.fromEntries(Object.keys(field).map(k =>
                [k, document.getElementById('fx_' + k).value.trim()]))
        })
        if (r.isConfirmed) {
            await put({ ...item, status: 'menunggu', pesan: '', data: { ...d, ...r.value } })
            kirim()
        }
        return daftar()
    }

        async function pengaturan() {
        const cfg = atur()
        const label = { pull: 'Penarikan ulang data dari server (menit)', kirim: 'Sinkronisasi ke server tiap (menit)' }
        const tanggal = { dari: 'Data order dari tanggal', sampai: 'Sampai tanggal' }
        const g = Object.entries(await garapan())
        const r = await Swal.fire({
            title: 'Pengaturan', width: '100%', showCancelButton: true, confirmButtonText: 'Simpan',
            html: Object.entries(label).map(([k, l]) =>
                `<label>${l}</label><br><input type="number" id="at_${k}" class="swal2-input"
                    min="${BATAS[k][0]}" max="${BATAS[k][1]}" value="${cfg[k]}"><br>`).join('') +
                Object.entries(tanggal).map(([k, l]) =>
                    `<label>${l}</label><br><input type="date" id="at_${k}" class="swal2-input" value="${esc(cfg[k])}"><br>`).join('') +
                `<small>Kosongkan tanggal untuk otomatis (${cfg.belakang} bulan sebelum sampai ${cfg.depan} bulan sesudah hari ini)</small>` +
                '<hr><b>Garapan saya</b> (centang untuk mengeluarkan)<br>' +
                (g.map(([k, i]) => `<label><input type="checkbox" class="keluar" value="${esc(k)}">
                    ${esc(i.KJ)} ${esc(i.ProductCode)} ${esc(i.ColorDescription)}</label><br>`).join('') || '-'),
            preConfirm: () => {
                const baru = { ...cfg }
                for (const k of Object.keys(label)) {
                    const n = parseInt(document.getElementById('at_' + k).value) || BAWAAN[k]
                    baru[k] = Math.min(BATAS[k][1], Math.max(BATAS[k][0], n))
                }
                for (const k of Object.keys(tanggal)) baru[k] = document.getElementById('at_' + k).value
                if (baru.dari && baru.sampai && baru.dari > baru.sampai) {
                    Swal.showValidationMessage('Tanggal awal tidak boleh lebih besar dari tanggal akhir')
                    return false
                }
                return { cfg: baru, keluar: [...document.querySelectorAll('.keluar:checked')].map(c => c.value) }
            }
        })
        if (!r.isConfirmed) return
        localStorage.setItem('atur_offline', JSON.stringify(r.value.cfg))
        const sisa = await garapan()
        r.value.keluar.forEach(k => delete sisa[k])
        await kvSet(garapanKey(), sisa)
        if (r.value.cfg.dari !== cfg.dari || r.value.cfg.sampai !== cfg.sampai) pull(true)
    }

    async function bersihkanLama() {
        for (const i of await semua())
            if (i.status === 'terkirim' && Date.now() - i.terkirimPada > 86400000) await del(i.uuid)
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.getElementById('btnAntrean')?.addEventListener('click', daftar)
        bersihkanLama().then(badge)
        kirim()
        pull()
        document.getElementById('btnAtur')?.addEventListener('click', pengaturan)
        let terakhirKirim = Date.now()
        setInterval(() => {
            if (Date.now() - terakhirKirim >= atur().kirim * 60000) {
                terakhirKirim = Date.now()
                kirim()
            }
            pull()
        }, 60000)
    })

    return { getJSON, cari, cariServer, gabung, tandai, simpan, dobel, belumTerhitung }
})()