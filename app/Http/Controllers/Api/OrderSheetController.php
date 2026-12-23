<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ordersheet;
use App\Models\VAllOrdersheetPlusCari;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Pagination\LengthAwarePaginator;

class OrderSheetController extends Controller
{
    public function index()
    {
        $auth = Auth::id();

        $orders = Ordersheet::with([
            'timbangans' => function ($q) {
                $q->select(
                    'id',
                    'id_user',
                    'id_ordersheet',
                    'no_box',
                    'berat',
                    'pcs',
                    'rasio_batas_beban_min',
                    'rasio_batas_beban_max',
                    'waktu_timbang'
                )->orderBy('waktu_timbang');
            }
        ])
            ->where('status', 'Success')
            ->whereHas('timbangans')
            ->select(
                'id',
                'Order_code',
                'KJ',
                'Buyer',
                'PO',
                'Style',
                'ColorDescription',
                'Line',
                'Qty_order',
                'PCS',
                'Ctn',
                'Less_Ctn',
                'Pcs_Less_Ctn',
                'Carton_weight_std',
                'Pcs_weight_std',
                'Gac_date',
                'Destination',
                'Inspector',
                'OPT_QC_TIMBANGAN',
                'SPV_QC',
                'CHIEF_FINISH_GOOD',
                'status',
                'created_at'
            )
            ->latest()
            ->get();

        // ── Level 1: KJ ──────────────────────────────────────────
        $groupedByKJ = $orders
            ->groupBy(fn($o) => trim($o->KJ ?? $o->Order_code))
            ->map(function ($kjOrders, $kj) {

                // ── Level 2: PO ───────────────────────────────────
                $byPO = $kjOrders
                    ->groupBy(fn($o) => $o->PO ?? '-')
                    ->map(function ($poOrders, $po) {

                        // ── Level 3: Style ────────────────────────
                        $byStyle = $poOrders
                            ->groupBy(fn($o) => $o->Style ?? '-')
                            ->map(function ($styleOrders, $style) {

                                // ── Level 4: Color ────────────────
                                $byColor = $styleOrders
                                    ->groupBy(fn($o) => $o->ColorDescription ?? '-')
                                    ->map(function ($colorOrders, $color) {

                                        // ── Level 5: ORDER ID (ini yg baru) ──
                                        // Group by id dulu, supaya record berbeda destination
                                        // tidak saling menimpa
                                        $byOrderId = $colorOrders
                                            ->groupBy(fn($o) => $o->id)
                                            ->map(function ($orderRows, $orderId) {

                                                // ── Level 6: Line ─────────
                                                $byLine = $orderRows
                                                    ->groupBy(fn($o) => $o->Line ?? '-')
                                                    ->sortKeys()
                                                    ->map(function ($lineOrders, $line) {
                                                        $timbangans = $lineOrders
                                                            ->flatMap(fn($o) => $o->timbangans)
                                                            ->sortBy('waktu_timbang')
                                                            ->values();

                                                        $firstOrder = $lineOrders->first();

                                                        return [
                                                            'line'         => $line,
                                                            'timbangans'   => $timbangans,
                                                            'qty_sudah'    => $timbangans->sum('pcs'),
                                                            'total_berat'  => $timbangans->sum('berat'),
                                                            'total_carton' => $timbangans->count(),
                                                            'carton_std'   => $firstOrder->Carton_weight_std,
                                                            'pcs_std'      => $firstOrder->Pcs_weight_std,
                                                            'inspector'    => $firstOrder->Inspector,
                                                            'opt_qc'       => $firstOrder->OPT_QC_TIMBANGAN,
                                                            'spv_qc'       => $firstOrder->SPV_QC,
                                                            'chief'        => $firstOrder->CHIEF_FINISH_GOOD,
                                                        ];
                                                    });

                                                $allT       = $byLine->flatMap(fn($l) => $l['timbangans']);
                                                $firstOrder = $orderRows->first();
                                                $firstDate  = optional(
                                                    $allT->sortBy('waktu_timbang')->first()
                                                )->waktu_timbang;

                                                return [
                                                    'order_id'     => $orderId,
                                                    'order_code'   => $firstOrder->Order_code,
                                                    'buyer'        => $firstOrder->Buyer        ?? '-',
                                                    'qty_order'    => $firstOrder->Qty_order    ?? 0,
                                                    'destination'  => $firstOrder->Destination  ?? '-',
                                                    'gac_date'     => $firstOrder->Gac_date
                                                        ? \Carbon\Carbon::parse($firstOrder->Gac_date)->format('d-m-Y')
                                                        : '-',
                                                    'less_ctn'     => $firstOrder->Less_Ctn     ?? '-',
                                                    'pcs_less_ctn' => $firstOrder->Pcs_Less_Ctn ?? '-',
                                                    'date'         => $firstDate
                                                        ? \Carbon\Carbon::parse($firstDate)->format('d-m-Y')
                                                        : 'Tanpa Tanggal',
                                                    'qty_sudah'    => $allT->sum('pcs'),
                                                    'total_berat'  => $allT->sum('berat'),
                                                    'total_carton' => $allT->count(),
                                                    'qty_sisa'     => max(0, intval($firstOrder->Qty_order) - $allT->sum('pcs')),
                                                    'by_line'      => $byLine,
                                                ];
                                            });

                                        // Aggregate semua timbangan dalam color ini (lintas order id)
                                        $allT = $byOrderId->flatMap(
                                            fn($o) => $o['by_line']->flatMap(fn($l) => $l['timbangans'])
                                        );

                                        return [
                                            'color'        => $color,
                                            'qty_sudah'    => $allT->sum('pcs'),
                                            'total_berat'  => $allT->sum('berat'),
                                            'total_carton' => $allT->count(),
                                            'by_order_id'  => $byOrderId, // <-- ganti by_line ke by_order_id
                                        ];
                                    });

                                $allT = $byColor->flatMap(
                                    fn($c) => $c['by_order_id']->flatMap(
                                        fn($o) => $o['by_line']->flatMap(fn($l) => $l['timbangans'])
                                    )
                                );

                                return [
                                    'style'        => $style,
                                    'qty_sudah'    => $allT->sum('pcs'),
                                    'total_berat'  => $allT->sum('berat'),
                                    'total_carton' => $allT->count(),
                                    'by_color'     => $byColor,
                                ];
                            });

                        $allT = $byStyle->flatMap(fn($s) => $s['by_color']->flatMap(
                            fn($c) => $c['by_order_id']->flatMap(
                                fn($o) => $o['by_line']->flatMap(fn($l) => $l['timbangans'])
                            )
                        ));

                        return [
                            'po'           => $po,
                            'qty_sudah'    => $allT->sum('pcs'),
                            'total_berat'  => $allT->sum('berat'),
                            'total_carton' => $allT->count(),
                            'by_style'     => $byStyle,
                        ];
                    });

                $allT = $byPO->flatMap(fn($p) => $p['by_style']->flatMap(
                    fn($s) => $s['by_color']->flatMap(
                        fn($c) => $c['by_order_id']->flatMap(
                            fn($o) => $o['by_line']->flatMap(fn($l) => $l['timbangans'])
                        )
                    )
                ));

                $first = $kjOrders->first();

                return [
                    'kj'           => $kj,
                    'buyer'        => $first->Buyer ?? '-',
                    'qty_sudah'    => $allT->sum('pcs'),
                    'total_berat'  => $allT->sum('berat'),
                    'total_carton' => $allT->count(),
                    'by_po'        => $byPO,
                ];
            });

        return view('order.index', compact('auth', 'groupedByKJ'));
    }

    /**
     * Ambil daftar buyer unik yang sudah pernah ditimbang
     */
    public function buyers()
    {
        $buyers = \App\Models\Ordersheet::where('status', 'Success')
            ->whereHas('timbangans')
            ->select('Buyer')
            ->distinct()
            ->orderBy('Buyer')
            ->pluck('Buyer')
            ->filter()
            ->values();

        return response()->json(['success' => true, 'buyers' => $buyers]);
    }

    /**
     * Laporan per buyer — struktur sama dengan formalReport tapi difilter Buyer
     */
    public function buyerReport(Request $request)
    {
        $start = $request->get('start', now()->format('Y-m-d'));
        $end   = $request->get('end',   now()->format('Y-m-d'));
        $buyer = $request->get('buyer', '');

        if (!$buyer) {
            return response()->json(['success' => false, 'message' => 'Buyer harus dipilih'], 422);
        }

        $orders = \App\Models\Ordersheet::with([
            'timbangans' => function ($q) use ($start, $end) {
                $q->select(
                    'id',
                    'id_user',
                    'id_ordersheet',
                    'no_box',
                    'berat',
                    'pcs',
                    'status',
                    'rasio_batas_beban_min',
                    'rasio_batas_beban_max',
                    'waktu_timbang'
                )
                    ->whereDate('waktu_timbang', '>=', $start)
                    ->whereDate('waktu_timbang', '<=', $end)
                    ->orderBy('waktu_timbang');
            }
        ])
            ->where('status', 'Success')
            ->where('Buyer', $buyer)
            ->whereHas('timbangans', function ($q) use ($start, $end) {
                $q->whereDate('waktu_timbang', '>=', $start)
                    ->whereDate('waktu_timbang', '<=', $end);
            })
            ->select(
                'id',
                'Order_code',
                'KJ',
                'Buyer',
                'PO',
                'Style',
                'ColorDescription',
                'Line',
                'Subcon',
                'checking_ke',
                'Qty_order',
                'PCS',
                'Ctn',
                'Less_Ctn',
                'Pcs_Less_Ctn',
                'Carton_weight_std',
                'Pcs_weight_std',
                'Gac_date',
                'Destination',
                'Inspector',
                'OPT_QC_TIMBANGAN',
                'SPV_QC',
                'CHIEF_FINISH_GOOD',
                'keterangan',
                'status',
                'created_at'
            )
            ->get()
            ->loadMissing('timbangans.user:id,username')
            ->filter(fn($o) => $o->timbangans->isNotEmpty());

        $nikeOrders    = $orders->filter(fn($o) => strtolower(trim($o->Buyer)) === 'nike');
        $nonNikeOrders = $orders->filter(fn($o) => strtolower(trim($o->Buyer)) !== 'nike');

        $nikeRows = $nikeOrders->map(function ($o) {
            $firstDate = optional($o->timbangans->first())->waktu_timbang;

            // source of truth, alih alih ambil dari field pcs di orderhseet (mengatasi jika ada less pcs)
            $pcsMajority = $o->timbangans->groupBy('pcs')
                ->sortByDesc(fn($g) => $g->count())
                ->keys()->first() ?? $o->PCS;

            return [
                'ordersheet_id'     => $o->id,
                'keterangan'        => $o->keterangan ?? '',
                'order_code'        => $o->Order_code,
                'kj'                => trim($o->KJ ?? '-'),
                'buyer'             => $o->Buyer,
                'style'             => $o->Style,
                'color'             => $o->ColorDescription,
                'pcs'               => $o->timbangans->groupBy('pcs')
                    ->sortByDesc(fn($g) => $g->count())
                    ->keys()->first() ?? $o->PCS,
                'qty_order'         => $o->Qty_order,
                'gac_date'          => $o->Gac_date
                    ? \Carbon\Carbon::parse($o->Gac_date)->format('d-m-Y') : '-',
                'destination'       => $o->Destination,
                'line'              => $o->Line,
                'subcon'            => $o->Subcon,
                'checking_ke'       => (int) ($o->checking_ke ?? 1),
                'carton_weight_std' => $o->Carton_weight_std,
                'tanggal'           => $firstDate
                    ? \Carbon\Carbon::parse($firstDate)->format('d-m-Y') : '-',
                'total_karton_target' => ($pcsMajority > 0 && $o->Qty_order > 0)
                    ? (int) ceil($o->Qty_order / $pcsMajority)
                    : 0,
                'timbangans'        => $o->timbangans->map(fn($t) => [
                    'id'            => $t->id,
                    'id_user'       => $t->id_user,
                    'operator'      => $t->user->username ?? '-',
                    'berat'         => $t->berat,
                    'waktu'         => $t->waktu_timbang,
                    'no_box'        => $t->no_box,    // ← tambah juga, dipakai di dialog
                    'status'        => $t->status,
                    'waktu_timbang' => $t->waktu_timbang  // ← ganti format agar konsisten
                        ? \Carbon\Carbon::parse($t->waktu_timbang)->format('Y-m-d H:i:s') : '-',
                    'rasio_batas_beban_min' => $t->rasio_batas_beban_min,
                    'rasio_batas_beban_max' => $t->rasio_batas_beban_max,
                ])->values()->toArray(),
            ];
        })->values()->toArray();

        $nonNikeBlocks = $nonNikeOrders
            ->groupBy(fn($o) => $o->Order_code . '|' . (int) ($o->checking_ke ?? 1))
            ->map(fn($grp) => $this->buildNonNikeBlock($grp))
            ->sortBy('_earliest_ts')
            ->values()
            ->toArray();

        return response()->json([
            'success'  => true,
            'nike'     => $nikeRows,
            'non_nike' => $nonNikeBlocks,
        ]);
    }

    private function buildNonNikeBlock($orderGroup): array
    {
        $first      = $orderGroup->first();
        $allTimbang = $orderGroup->flatMap(fn($o) => $o->timbangans)
            ->sortBy('waktu_timbang')->values();

        $byLine = $orderGroup->groupBy('Line')->sortKeys()->map(function ($lineOrders, $line) use ($first) {
            $timbangans = $lineOrders->flatMap(fn($o) => $o->timbangans)
                ->sortBy('waktu_timbang')->values();

            $pcsMajority = $first->timbangans->groupBy('pcs')
                ->sortByDesc(fn($g) => $g->count())
                ->keys()->first() ?? $first->PCS;

            return [
                'line'         => $line,
                'timbangans'   => $timbangans->map(fn($t) => [
                    'id'                    => $t->id,
                    'id_user'               => $t->id_user,
                    'operator'              => $t->user->username ?? '-',
                    'no_box'                => $t->no_box,
                    'status'                => $t->status,
                    'berat'                 => $t->berat,
                    'pcs'                   => $t->pcs,
                    'waktu_timbang'         => optional(
                        $t->waktu_timbang instanceof \Carbon\Carbon
                            ? $t->waktu_timbang
                            : \Carbon\Carbon::parse($t->waktu_timbang)
                    )->format('Y-m-d H:i:s'),
                    'rasio_batas_beban_min' => $t->rasio_batas_beban_min,
                    'rasio_batas_beban_max' => $t->rasio_batas_beban_max,
                ])->values()->toArray(),
                'total_carton' => $timbangans->count(),
                'total_karton_target' => ($pcsMajority > 0 && $first->Qty_order > 0)
                    ? (int) ceil($first->Qty_order / $pcsMajority)
                    : 0,
                'total_berat'  => $timbangans->sum('berat'),
                'qty_sudah'    => $timbangans->sum('pcs'),
            ];
        })->values()->toArray();

        // Ambil waktu timbang PALING AWAL dari seluruh timbangan di block ini
        // → dipakai sebagai kunci urutan kronologis
        $earliestTimbang = optional($allTimbang->first())->waktu_timbang;
        $earliestTs      = $earliestTimbang
            ? (\Carbon\Carbon::parse($earliestTimbang)->timestamp)
            : 0;

        $pcsMajority = $allTimbang->groupBy('pcs')
            ->sortByDesc(fn($g) => $g->count())
            ->keys()->first() ?? $first->PCS;


        return [
            'ordersheet_id'     => $first->id,          // ← tambahkan
            'keterangan'        => $first->keterangan ?? '', // ← tambahkan
            'order_code'        => $first->Order_code,
            'kj'                => trim($first->KJ ?? '-'),
            'buyer'             => $first->Buyer,
            'po'                => $first->PO,
            'style'             => $first->Style,
            'color'             => $first->ColorDescription,
            'line_list'         => $orderGroup->pluck('Line')->unique()->sort()->values()->toArray(),
            'line'              => $first->Line,
            'subcon'            => $first->Subcon,
            'checking_ke'       => (int) ($first->checking_ke ?? 1),
            'pcs_default'       => $pcsMajority,
            'qty_order'         => $first->Qty_order,
            'less_ctn'          => $first->Less_Ctn,
            'pcs_less_ctn'      => $first->Pcs_Less_Ctn,
            'carton_weight_std' => $first->Carton_weight_std,
            'pcs_weight_std'    => $first->Pcs_weight_std,
            'gac_date'          => $first->Gac_date
                ? \Carbon\Carbon::parse($first->Gac_date)->format('d/m/Y') : '-',
            'destination'       => $first->Destination,
            'inspector'         => $first->Inspector,
            'opt_qc'            => $first->OPT_QC_TIMBANGAN,
            'spv_qc'            => $first->SPV_QC,
            'chief'             => $first->CHIEF_FINISH_GOOD,
            'total_carton'      => $allTimbang->count(),
            'total_berat'       => $allTimbang->sum('berat'),
            'qty_sudah'         => $allTimbang->sum('pcs'),
            'by_line'           => $byLine,

            // ← TAMBAHAN: timestamp waktu timbang pertama, untuk sorting kronologis
            '_earliest_ts'      => $earliestTs,
        ];
    }

    public function formalReport(Request $request)
    {
        // \Illuminate\Support\Facades\Log::info('masuk formalReport');

        $start = $request->get('start', now()->format('Y-m-d'));
        $end   = $request->get('end',   now()->format('Y-m-d'));

        $orders = \App\Models\Ordersheet::with([
            'timbangans' => function ($q) use ($start, $end) {
                $q->select(
                    'id',
                    'id_user',
                    'id_ordersheet',
                    'no_box',
                    'berat',
                    'pcs',
                    'status',
                    'rasio_batas_beban_min',
                    'rasio_batas_beban_max',
                    'waktu_timbang'
                )
                    ->whereDate('waktu_timbang', '>=', $start)
                    ->whereDate('waktu_timbang', '<=', $end)
                    ->orderBy('waktu_timbang');
            }
        ])
            ->where('status', 'Success')
            ->whereHas('timbangans', function ($q) use ($start, $end) {
                $q->whereDate('waktu_timbang', '>=', $start)
                    ->whereDate('waktu_timbang', '<=', $end);
            })
            ->select(
                'id',
                'Order_code',
                'KJ',
                'Buyer',
                'PO',
                'Style',
                'ColorDescription',
                'Line',
                'Subcon',
                'checking_ke',
                'Qty_order',
                'PCS',
                'Ctn',
                'Less_Ctn',
                'Pcs_Less_Ctn',
                'Carton_weight_std',
                'Pcs_weight_std',
                'Gac_date',
                'Destination',
                'Inspector',
                'OPT_QC_TIMBANGAN',
                'SPV_QC',
                'CHIEF_FINISH_GOOD',
                'keterangan',
                'status',
                'created_at' // ← tambah keterangan
            )
            ->get()
            ->loadMissing('timbangans.user:id,username')
            ->filter(fn($o) => $o->timbangans->isNotEmpty());

        // Pisah Nike vs Non-Nike
        $nike    = $orders->filter(fn($o) => strtolower(trim($o->Buyer)) === 'nike');
        $nonNike = $orders->filter(fn($o) => strtolower(trim($o->Buyer)) !== 'nike');

        // ── Format NIKE (tidak berubah dari versi asli) ──
        $nikeRows = $nike->map(function ($o) {
            $firstDate = optional($o->timbangans->first())->waktu_timbang;
            $pcsMajority = $o->timbangans->groupBy('pcs')
                ->sortByDesc(fn($g) => $g->count())
                ->keys()->first() ?? $o->PCS;
            return [
                'ordersheet_id' => $o->id,           // ← tambahkan
                'keterangan'    => $o->keterangan ?? '', // ← tambahkan
                'order_code'        => $o->Order_code,
                'kj'                => trim($o->KJ ?? '-'),
                'buyer'             => $o->Buyer,
                'style'             => $o->Style,
                'color'             => $o->ColorDescription,
                // 'pcs'               => $o->PCS,
                // Dengan ini — ambil nilai pcs yang paling sering muncul di timbangans:
                'pcs' => $o->timbangans->groupBy('pcs')
                    ->sortByDesc(fn($g) => $g->count())
                    ->keys()
                    ->first() ?? $o->PCS,
                'qty_order'         => $o->Qty_order,
                'gac_date'          => $o->Gac_date
                    ? \Carbon\Carbon::parse($o->Gac_date)->format('d-m-Y') : '-',
                'destination'       => $o->Destination,
                'line'              => $o->Line,
                'subcon'            => $o->Subcon,
                'checking_ke'       => (int) ($o->checking_ke ?? 1),
                'carton_weight_std' => $o->Carton_weight_std,
                'tanggal'           => $firstDate
                    ? \Carbon\Carbon::parse($firstDate)->format('d-m-Y') : '-',
                'total_karton_target' => ($pcsMajority > 0 && $o->Qty_order > 0)
                    ? (int) ceil($o->Qty_order / $pcsMajority)
                    : 0,
                'timbangans'        => $o->timbangans->map(fn($t) => [
                    'id'       => $t->id,
                    'id_user'  => $t->id_user,
                    'operator' => $t->user->username ?? '-',
                    'berat' => $t->berat,
                    'waktu' => $t->waktu_timbang,
                    'no_box'   => $t->no_box,    // ← tambah juga, dipakai di dialog
                    'status'   => $t->status,
                    'waktu_timbang' => $t->waktu_timbang  // ← ganti format agar konsisten
                        ? \Carbon\Carbon::parse($t->waktu_timbang)->format('Y-m-d H:i:s') : '-',
                    'rasio_batas_beban_min' => $t->rasio_batas_beban_min,
                    'rasio_batas_beban_max' => $t->rasio_batas_beban_max,
                ])->values()->toArray(),
            ];
        })->values()->toArray();

        // ── Format NON-NIKE ──
        // KEY CHANGE: groupBy pakai Order_code|checking_ke, bukan Order_code saja.
        // Hasilnya: Order yang sama tapi beda sesi checking → block terpisah.
        $nonNikeBlocks = $nonNike
            ->groupBy(fn($o) => $o->Order_code . '|' . (int) ($o->checking_ke ?? 1))
            ->map(fn($grp) => $this->buildNonNikeBlock($grp))
            // Urutkan: Order_code ASC, lalu checking_ke ASC (sesi 1 → 2 → 3…)
            // ->sortBy([
            //     fn($a, $b) => strcmp($a['order_code'], $b['order_code']),
            //     fn($a, $b) => $a['checking_ke'] <=> $b['checking_ke'],
            // ])
            ->sortBy('_earliest_ts')
            ->values()
            ->toArray();

        return response()->json([
            'success'  => true,
            'nike'     => $nikeRows,
            'non_nike' => $nonNikeBlocks,
        ]);
    }

    public function myReport(Request $request)
    {
        $userId = \Illuminate\Support\Facades\Auth::id();
        $start  = $request->get('start', now()->format('Y-m-d'));
        $end    = $request->get('end',   now()->format('Y-m-d'));

        $orders = \App\Models\Ordersheet::with([
            'timbangans' => function ($q) use ($start, $end, $userId) {
                $q->select(
                    'id',
                    'id_user',
                    'id_ordersheet',
                    'id_user',
                    'no_box',
                    'berat',
                    'pcs',
                    'status',
                    'rasio_batas_beban_min',
                    'rasio_batas_beban_max',
                    'waktu_timbang'
                )
                    ->where('id_user', $userId)
                    ->whereDate('waktu_timbang', '>=', $start)
                    ->whereDate('waktu_timbang', '<=', $end)
                    ->orderBy('waktu_timbang');
            }
        ])
            ->where('status', 'Success')
            ->whereHas('timbangans', function ($q) use ($start, $end, $userId) {
                $q->where('id_user', $userId)
                    ->whereDate('waktu_timbang', '>=', $start)
                    ->whereDate('waktu_timbang', '<=', $end);
            })
            ->select(
                'id',
                'Order_code',
                'KJ',
                'Buyer',
                'PO',
                'Style',
                'ColorDescription',
                'Line',
                'Subcon',
                'checking_ke',
                'Qty_order',
                'PCS',
                'Ctn',
                'Less_Ctn',
                'Pcs_Less_Ctn',
                'Carton_weight_std',
                'Pcs_weight_std',
                'Gac_date',
                'Destination',
                'Inspector',
                'OPT_QC_TIMBANGAN',
                'SPV_QC',
                'CHIEF_FINISH_GOOD',
                'keterangan',
                'status',
                'created_at'
            )
            ->get()
            ->loadMissing('timbangans.user:id,username')
            ->filter(fn($o) => $o->timbangans->isNotEmpty());

        $nike    = $orders->filter(fn($o) => strtolower(trim($o->Buyer)) === 'nike');
        $nonNike = $orders->filter(fn($o) => strtolower(trim($o->Buyer)) !== 'nike');

        // Nike rows (sama seperti formalReport)
        $nikeRows = $nike->map(function ($o) {
            $firstDate = optional($o->timbangans->first())->waktu_timbang;
            $pcsMajority = $o->timbangans->groupBy('pcs')
                ->sortByDesc(fn($g) => $g->count())
                ->keys()->first() ?? $o->PCS;
            return [
                'ordersheet_id' => $o->id,           // ← tambahkan
                'keterangan'    => $o->keterangan ?? '', // ← tambahkan
                'order_code'        => $o->Order_code,
                'kj'                => trim($o->KJ ?? '-'),
                'buyer'             => $o->Buyer,
                'style'             => $o->Style,
                'color'             => $o->ColorDescription,
                // 'pcs'               => $o->PCS,
                // Dengan ini — ambil nilai pcs yang paling sering muncul di timbangans:
                'pcs' => $o->timbangans->groupBy('pcs')
                    ->sortByDesc(fn($g) => $g->count())
                    ->keys()
                    ->first() ?? $o->PCS,
                'qty_order'         => $o->Qty_order,
                'gac_date'          => $o->Gac_date
                    ? \Carbon\Carbon::parse($o->Gac_date)->format('d-m-Y') : '-',
                'destination'       => $o->Destination,
                'line'              => $o->Line,
                'subcon'            => $o->Subcon,
                'checking_ke'       => (int) ($o->checking_ke ?? 1),
                'carton_weight_std' => $o->Carton_weight_std,
                'tanggal'           => $firstDate
                    ? \Carbon\Carbon::parse($firstDate)->format('d-m-Y') : '-',
                'total_karton_target' => ($pcsMajority > 0 && $o->Qty_order > 0)
                    ? (int) ceil($o->Qty_order / $pcsMajority)
                    : 0,
                'timbangans'        => $o->timbangans->map(fn($t) => [
                    'id'       => $t->id,        // ← tambah
                    'id_user'  => $t->id_user,
                    'operator' => $t->user->username ?? '-',
                    'berat'    => $t->berat,
                    'no_box'   => $t->no_box,    // ← tambah juga, dipakai di dialog
                    'status'   => $t->status,
                    'waktu_timbang' => $t->waktu_timbang  // ← ganti format agar konsisten
                        ? \Carbon\Carbon::parse($t->waktu_timbang)->format('Y-m-d H:i:s') : '-',
                    'waktu' => $t->waktu_timbang
                        ? \Carbon\Carbon::parse($t->waktu_timbang)->format('H:i') : '-',
                    'rasio_batas_beban_min' => $t->rasio_batas_beban_min,
                    'rasio_batas_beban_max' => $t->rasio_batas_beban_max,
                ])->values()->toArray(),
            ];
        })->values()->toArray();

        // KEY CHANGE: sama dengan formalReport — groupBy pakai Order_code|checking_ke
        $nonNikeBlocks = $nonNike
            ->groupBy(fn($o) => $o->Order_code . '|' . (int) ($o->checking_ke ?? 1))
            ->map(fn($grp) => $this->buildNonNikeBlock($grp))
            // ->sortBy([
            //     fn($a, $b) => strcmp($a['order_code'], $b['order_code']),
            //     fn($a, $b) => $a['checking_ke'] <=> $b['checking_ke'],
            // ])
            ->sortBy('_earliest_ts')
            ->values()
            ->toArray();

        return response()->json([
            'success'  => true,
            'nike'     => $nikeRows,
            'non_nike' => $nonNikeBlocks,
        ]);
    }

    public function reportData()
    {
        $today = Carbon::today();

        $orders = Ordersheet::with([
            'timbangans' => function ($q) use ($today) {
                $q->whereDate('waktu_timbang', $today)
                    ->select('id', 'id_ordersheet', 'no_box', 'berat', 'waktu_timbang');
            }
        ])
            ->where('status', 'Success')
            ->whereHas('timbangans', function ($q) use ($today) {
                $q->whereDate('waktu_timbang', $today);
            })
            ->latest()
            ->get();

        $grouped = $orders->groupBy(function ($item) {
            return Carbon::today()->format('d-m-Y') . '|' . $item->Buyer;
        });

        return response()->json([
            'success' => true,
            'data' => $grouped
        ]);
    }

    // public function getData(Request $request)
    // {
    //     $search = $request->query('search');
    //     $startDate = $request->query('start_date');
    //     $endDate = $request->query('end_date');
    //     $perPage = 10;

    //     $query = VAllOrdersheetPlusCari::query();

    //     if ($search) {
    //         $query->where(function ($q) use ($search) {
    //             $q->where('ID', 'LIKE', "%{$search}%")
    //                 ->orWhere('KJ', 'LIKE', "%{$search}%")
    //                 ->orWhere('ProductCode', 'LIKE', "%{$search}%")
    //                 ->orWhere('ColorDescription', 'LIKE', "%{$search}%")
    //                 ->orWhere('Buyer', 'LIKE', "%{$search}%")
    //                 ->orWhere('PurchaseOrderNumber', 'LIKE', "%{$search}%")
    //                 ->orWhere('ProductName', 'LIKE', "%{$search}%")
    //                 ->orWhere('Qty', 'LIKE', "%{$search}%");
    //         });
    //     }

    //     if ($startDate && $endDate) {
    //         $query->whereBetween('created_at', [$startDate, $endDate]);
    //     } elseif ($startDate) {
    //         $query->where('created_at', '>=', $startDate);
    //     } elseif ($endDate) {
    //         $query->where('created_at', '<=', $endDate);
    //     }

    //     $data = $query->orderBy('created_at', 'desc')->paginate($perPage);

    //     return response()->json([
    //         'success' => true,
    //         'total' => $data->total(),
    //         'current_page' => $data->currentPage(),
    //         'last_page' => $data->lastPage(),
    //         'data' => $data->items(),
    //     ]);
    // }

    // API Kanindo
    public function getData(Request $request)
    {
        $search    = $request->query('search');
        $startDate = $request->query('start_date');
        $endDate   = $request->query('end_date');
        // $perPage   = 10;
        $perPage = min((int) $request->query('per_page', 10), 9999);
        $page      = (int) $request->query('page', 1);

        $queryParams = array_filter([
            'search'     => $search,
            'start_date' => $startDate,
            'end_date'   => $endDate,
        ]);


        // Cache key unik per kombinasi parameter
        $cacheKey = 'ordersheet_' . md5(serialize($queryParams));

        try {
            // VALIDASI: Batasi range tanggal maksimal 3 bulan

            // if ($startDate && $endDate) {
            //     $start = strtotime($startDate);
            //     $end = strtotime($endDate);
            //     $diffDays = ($end - $start) / 86400;

            //     if ($diffDays > 90) {
            //         return response()->json([
            //             'success' => false,
            //             'message' => 'Range tanggal maksimal 3 bulan (90 hari)'
            //         ], 422);
            //     }
            // }

            // Cache data mentah selama 5 menit

            // Semua request dengan parameter sama hanya fetch 1x ke server sewing
            $items = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($queryParams) {

                // Log::info('Fetching dari server sewing', $queryParams);

                // Build URL manual agar semicolon tidak di-encode
                $baseUrl = 'http://192.168.0.20/sewing/qa/ordersheet/get_ordersheet_data_json';
                $queryString = http_build_query($queryParams, '', '&', PHP_QUERY_RFC3986);

                // Kembalikan semicolon yang ter-encode
                $queryString = str_replace('%3B', ';', $queryString);

                $fullUrl = $baseUrl . '?' . $queryString;

                // Log::info('URL yang dipanggil: ' . $fullUrl);

                $response = Http::timeout(60)->get($fullUrl);

                // Log::info('Response status: ' . $response->status());
                // Log::info('Response body: ' . $response->body());

                if (!$response->successful()) {
                    // Log::error('Sewing API gagal', [
                    //     'status' => $response->status(),

                    //     // Jangan log body 2.4MB! Cukup 500 char pertama
                    //     'body'   => substr($response->body(), 0, 500),
                    //     'params' => $queryParams
                    // ]);
                    throw new \RuntimeException('Server sewing error: ' . $response->status());
                }

                $json = $response->json();

                $rawData = null;
                if (isset($json['data']) && is_array($json['data'])) {
                    $rawData = $json['data'];
                } elseif (is_array($json) && array_is_list($json)) {
                    $rawData = $json;
                }

                if (!is_array($rawData)) {
                    throw new \RuntimeException('Struktur data dari server sewing tidak sesuai');
                }

                // Map + deduplikasi + sort — dilakukan SEKALI, lalu di-cache
                return collect($rawData)
                    ->map(fn($item) => [
                        'id'                  => data_get($item, 'id') ?? data_get($item, 'ID'),
                        'KJ'                  => data_get($item, 'KJ') ?? data_get($item, 'KJ'),
                        'ProductCode'         => data_get($item, 'ProductCode') ?? data_get($item, 'Style'),
                        'ColorDescription'    => data_get($item, 'ColorDescription') ?? data_get($item, 'Color'),
                        'Buyer'               => data_get($item, 'Buyer') ?? data_get($item, 'buyer'),
                        'PurchaseOrderNumber' => data_get($item, 'PurchaseOrderNumber') ?? data_get($item, 'po_number') ?? data_get($item, 'PO'),
                        'ProductName'         => data_get($item, 'ProductName') ?? data_get($item, 'product_name'),
                        'Qty'                 => data_get($item, 'Qty') ?? data_get($item, 'qty') ?? 0,
                        'ActualFOB'           => data_get($item, 'ActualFOB') ?? data_get($item, 'actual_fob'),
                        'GAC'                 => data_get($item, 'GAC') ?? data_get($item, 'GAC'),
                        'FinalDestination'    => data_get($item, 'FinalDestination') ?? data_get($item, 'FinalDestination'),
                        // 'DocumentDate'        => data_get($item, 'DocumentDate') ?? data_get($item, 'document_date') ?? data_get($item, 'date'),
                    ])
                    ->unique('id')
                    ->sortByDesc(fn($item) => strtotime($item['GAC'] ?? '1970-01-01'))
                    ->values()
                    ->all(); // ✅ simpan sebagai array biasa di cache, bukan Collection
            });

            $items = collect($items);

            // Pagination
            $total    = $items->count();
            $results  = $items->slice(($page - 1) * $perPage, $perPage)->values();

            $paginator = new LengthAwarePaginator($results, $total, $perPage, $page, [
                'path' => $request->url()
            ]);

            // ✅ TAMBAHKAN LOG DI SINI
            // Log::info("Data dikirim ke browser :", $paginator->items());

            return response()->json([
                'success'      => true,
                'total'        => $paginator->total(),
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'data'         => $paginator->items(),
            ]);
        } catch (\RuntimeException $e) {
            // Error yang kita throw sendiri (API gagal, struktur salah)
            return response()->json(['success' => false, 'message' => $e->getMessage()], 502);
        } catch (\Exception $e) {
            Log::error('Error di OrderSheetController', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile() . ':' . $e->getLine(),
            ]);
            return response()->json(['success' => false, 'message' => 'Terjadi kesalahan server'], 500);
        }
    }

    /**
     * Print semua, atau filter by buyer
     */
    public function print($buyer = null)
    {
        $auth = Auth::user();

        $orders = Ordersheet::with([
            'timbangans' => function ($q) {
                $q->select(
                    'id',
                    'id_ordersheet',
                    'no_box',
                    'berat',
                    'pcs',
                    'rasio_batas_beban_min',
                    'rasio_batas_beban_max',
                    'waktu_timbang'
                )
                    ->orderBy('waktu_timbang');
            }
        ])
            ->where('status', 'Success')
            ->whereHas('timbangans')
            ->select(
                'id',
                'Order_code',
                'KJ',
                'Buyer',
                'PO',
                'Style',
                'line',
                'Qty_order',
                'PCS',
                'Ctn',
                'Less_Ctn',
                'Pcs_Less_Ctn',
                'Carton_weight_std',
                'Pcs_weight_std',
                'Gac_date',
                'Destination',
                'Inspector',
                'OPT_QC_TIMBANGAN',
                'SPV_QC',
                'CHIEF_FINISH_GOOD',
                'status',
                'created_at'
            )
            ->latest()
            ->get();

        if ($buyer) {
            $orders = $orders->where('Buyer', $buyer);
        }

        // Group by KJ → sub-group by line
        $groupedByKJ = $orders->groupBy(function ($item) {
            return $item->KJ ?? $item->Order_code;
        })->map(function ($kjOrders) {
            $byLine        = $kjOrders->groupBy('line')->sortKeys();
            $allTimbangans = $kjOrders->flatMap(fn($o) => $o->timbangans)->sortBy('waktu_timbang')->values();
            $first         = $kjOrders->first();

            $firstDate = optional($allTimbangans->first())->waktu_timbang;
            $date      = $firstDate
                ? \Carbon\Carbon::parse($firstDate)->format('d-m-Y')
                : 'Tanpa Tanggal';

            return [
                'kj'            => $first->KJ ?? $first->Order_code,
                'order_code'    => $first->Order_code,
                'buyer'         => $first->Buyer ?? '-',
                'style'         => $first->Style ?? '-',
                'po'            => $first->PO ?? '-',
                'line_list'     => $byLine->keys()->sort()->values(),
                'date'          => $date,
                'qty_total'     => intval($first->Qty_order) ?: 0,
                'qty_sudah'     => $allTimbangans->sum('pcs'),
                'total_berat'   => $allTimbangans->sum('berat'),
                'total_carton'  => $allTimbangans->count(),
                'carton_std'    => $first->Carton_weight_std,
                'pcs_std'       => $first->Pcs_weight_std,
                'less_ctn'      => $first->Less_Ctn,
                'pcs_less_ctn'  => $first->Pcs_Less_Ctn,
                'gac_date'      => $first->Gac_date
                    ? \Carbon\Carbon::parse($first->Gac_date)->format('d-m-Y')
                    : '-',
                'destination'   => $first->Destination ?? '-',
                'inspector'     => $first->Inspector ?? '-',
                'opt_qc'        => $first->OPT_QC_TIMBANGAN ?? '-',
                'spv_qc'        => $first->SPV_QC ?? '-',
                'chief'         => $first->CHIEF_FINISH_GOOD ?? '-',
                'by_line'       => $byLine,
                'all_timbangans' => $allTimbangans,
            ];
        });

        return view('order.print', compact('auth', 'groupedByKJ'));
    }

    /**
     * Print by Order Code spesifik
     */
    public function printByOrderCode($orderCode)
    {
        $auth = Auth::user();

        $orders = Ordersheet::with([
            'timbangans' => function ($q) {
                $q->select(
                    'id',
                    'id_ordersheet',
                    'no_box',
                    'berat',
                    'pcs',
                    'rasio_batas_beban_min',
                    'rasio_batas_beban_max',
                    'waktu_timbang'
                )
                    ->orderBy('waktu_timbang');
            }
        ])
            ->where('status', 'Success')
            ->where('Order_code', $orderCode)
            ->whereHas('timbangans')
            ->select(
                'id',
                'Order_code',
                'KJ',
                'Buyer',
                'PO',
                'Style',
                'line',
                'Qty_order',
                'PCS',
                'Ctn',
                'Less_Ctn',
                'Pcs_Less_Ctn',
                'Carton_weight_std',
                'Pcs_weight_std',
                'Gac_date',
                'Destination',
                'Inspector',
                'OPT_QC_TIMBANGAN',
                'SPV_QC',
                'CHIEF_FINISH_GOOD',
                'status',
                'created_at'
            )
            ->latest()
            ->get();

        // Sama strukturnya, hanya 1 KJ
        $groupedByKJ = $orders->groupBy(function ($item) {
            return $item->KJ ?? $item->Order_code;
        })->map(function ($kjOrders) {
            $byLine        = $kjOrders->groupBy('line')->sortKeys();
            $allTimbangans = $kjOrders->flatMap(fn($o) => $o->timbangans)->sortBy('waktu_timbang')->values();
            $first         = $kjOrders->first();

            $firstDate = optional($allTimbangans->first())->waktu_timbang;
            $date      = $firstDate
                ? \Carbon\Carbon::parse($firstDate)->format('d-m-Y')
                : 'Tanpa Tanggal';

            return [
                'kj'            => $first->KJ ?? $first->Order_code,
                'order_code'    => $first->Order_code,
                'buyer'         => $first->Buyer ?? '-',
                'style'         => $first->Style ?? '-',
                'po'            => $first->PO ?? '-',
                'line_list'     => $byLine->keys()->sort()->values(),
                'date'          => $date,
                'qty_total'     => intval($first->Qty_order) ?: 0,
                'qty_sudah'     => $allTimbangans->sum('pcs'),
                'total_berat'   => $allTimbangans->sum('berat'),
                'total_carton'  => $allTimbangans->count(),
                'carton_std'    => $first->Carton_weight_std,
                'pcs_std'       => $first->Pcs_weight_std,
                'less_ctn'      => $first->Less_Ctn,
                'pcs_less_ctn'  => $first->Pcs_Less_Ctn,
                'gac_date'      => $first->Gac_date
                    ? \Carbon\Carbon::parse($first->Gac_date)->format('d-m-Y')
                    : '-',
                'destination'   => $first->Destination ?? '-',
                'inspector'     => $first->Inspector ?? '-',
                'opt_qc'        => $first->OPT_QC_TIMBANGAN ?? '-',
                'spv_qc'        => $first->SPV_QC ?? '-',
                'chief'         => $first->CHIEF_FINISH_GOOD ?? '-',
                'by_line'       => $byLine,
                'all_timbangans' => $allTimbangans,
            ];
        });

        return view('order.print', compact('auth', 'groupedByKJ'));
    }

    public function getCheckingInfo(Request $request)
    {
        $orderCode  = $request->get('order_code');
        $line       = $request->get('line');
        $subcon     = $request->get('subcon');
        $checkingKe = $request->get('checking_ke', null);

        // Log::info('getCheckingInfo params:', [
        //     'order_code'  => $orderCode,
        //     'line'        => $line,
        //     'subcon'      => $subcon,
        //     'checking_ke' => $checkingKe,
        // ]);

        // Bangun base query DULU
        $baseQuery = Ordersheet::where('Order_code', $orderCode);

        if ($line) {
            $baseQuery->where('Line', $line);
        } elseif ($subcon) {
            $baseQuery->where('Subcon', $subcon);
        }

        // Ambil max_checking
        $maxChecking  = (int) ((clone $baseQuery)->max('checking_ke') ?? 0);
        $totalCartons = 0;

        if ($checkingKe) {
            // Hitung carton untuk checking_ke spesifik yang diminta (untuk modal progress)
            $specificOrdersheet = (clone $baseQuery)->where('checking_ke', $checkingKe)->first();
            $totalCartons = $specificOrdersheet ? $specificOrdersheet->timbangans()->count() : 0;
        } elseif ($maxChecking > 0) {
            // Behavior lama — ambil dari max_checking (untuk prompt pilih sesi)
            $lastOrdersheet = (clone $baseQuery)->where('checking_ke', $maxChecking)->first();
            $totalCartons   = $lastOrdersheet ? $lastOrdersheet->timbangans()->count() : 0;
        }

        // Tambah: hitung pcs per karton dari timbangans yang ada
        $pcsPerCarton = 0;
        $qtyOrder = 0;

        $targetOrdersheet = (clone $baseQuery)->first();
        if ($targetOrdersheet) {
            $qtyOrder = (int) $targetOrdersheet->Qty_order;
            // Ambil pcs yang paling sering muncul di timbangans (sama seperti report.js)
            $pcsPerCarton = (int) ($targetOrdersheet->timbangans()
                ->select('pcs')
                ->get()
                ->groupBy('pcs')
                ->sortByDesc(fn($g) => $g->count())
                ->keys()
                ->first() ?? $targetOrdersheet->PCS ?? 0);
        }

        $refOrdersheet = (clone $baseQuery)->orderByDesc('checking_ke')->first();

        // Log::info('ref ordersheet:', [
        //     'id'          => $refOrdersheet?->id,
        //     'Order_code'  => $refOrdersheet?->Order_code,
        //     'Line'        => $refOrdersheet?->Line,
        //     'checking_ke' => $refOrdersheet?->checking_ke,
        //     'Qty_order'   => $refOrdersheet?->Qty_order,
        //     'PCS'         => $refOrdersheet?->PCS,
        // ]);

        // Cek timbangans langsung
        if ($refOrdersheet) {
            $allTimbang = $refOrdersheet->timbangans()->get(['id', 'pcs', 'berat']);
            // Log::info('timbangans count:', ['count' => $allTimbang->count()]);
            // Log::info('timbangans sample:', $allTimbang->take(3)->toArray());
        }

        // Log::info('total cartons : ' . $totalCartons);
        // Log::info('pcs per cartons : ' . $pcsPerCarton);

        return response()->json([
            'success'        => true,
            'max_checking'   => $maxChecking,
            'next_checking'  => $maxChecking + 1,
            'total_cartons'  => $totalCartons,
            'pcs_per_carton'  => $pcsPerCarton,
            'qty_order'       => $qtyOrder,
        ]);
    }

    public function updateKeterangan(Request $request)
    {
        $request->validate([
            'ordersheet_id' => 'required|integer|exists:ordersheets,id',
            'keterangan'    => 'nullable|string|max:500',
        ]);

        $ordersheet = Ordersheet::where('id', $request->ordersheet_id)
            ->where('id_user', Auth::id()) // pastikan hanya milik user sendiri
            ->firstOrFail();

        $ordersheet->keterangan = $request->keterangan;
        $ordersheet->save();

        return response()->json([
            'success'    => true,
            'message'    => 'Keterangan berhasil disimpan.',
            'keterangan' => $ordersheet->keterangan,
        ]);
    }

    public function getKeterangan(Request $request)
    {
        $orderCode = $request->get('order_code');
        $line      = $request->get('line');
        $subcon    = $request->get('subcon');
        $checking  = $request->get('checking_ke', 1);

        $query = \App\Models\Ordersheet::where('Order_code', $orderCode)
            ->where('checking_ke', $checking);

        if ($line)   $query->where('Line',   $line);
        if ($subcon) $query->where('Subcon', $subcon);

        $ordersheet = $query->first();

        return response()->json([
            'success'        => true,
            'ordersheet_id'  => $ordersheet?->id,
            'keterangan'     => $ordersheet?->keterangan ?? '',
        ]);
    }

    // Order yang sesi checking terakhirnya sudah penuh (semua line dijumlahkan)
    public function statusOrder()
    {
        $r = (new \App\Models\Timbangan_riwayat)->getTable();
        $o = (new Ordersheet)->getTable();

        $rows = \App\Models\Timbangan_riwayat::query()
            ->join($o, "$o.id", '=', "$r.id_ordersheet")
            ->selectRaw("$o.Order_code as kode, $o.checking_ke as ke, $r.pcs as pcs,
                MAX($o.Qty_order) as qty, MAX($o.ColorDescription) as color, COUNT(*) as n")
            ->groupBy("$o.Order_code", "$o.checking_ke", "$r.pcs")
            ->toBase()
            ->get();

        $selesai = $rows->groupBy('kode')->map(function ($g, $kode) {
            $g = $g->where('ke', $g->max('ke'));
            $pcs = (int) $g->sortByDesc('n')->first()->pcs;
            $qty = (int) $g->max('qty');
            $penuh = $pcs > 0 && $qty > 0 && $g->sum('n') >= ceil($qty / $pcs);

            return $penuh ? ['order_code' => (string) $kode, 'color' => $g->first()->color] : null;
        })->filter()->values();

        return response()->json(['success' => true, 'selesai' => $selesai]);
    }

    public function getOrderDefaults(Request $request)
    {
        $orderCode = $request->get('order_code');

        if (!$orderCode) {
            return response()->json(['success' => false, 'message' => 'order_code wajib diisi'], 422);
        }

        // Ambil ordersheet TERAKHIR dengan order_code ini yang sudah pernah ditimbang
        $ordersheet = Ordersheet::where('Order_code', $orderCode)
            ->whereHas('timbangans')
            ->with(['timbangans' => function ($q) {
                $q->orderByDesc('waktu_timbang');
            }])
            ->orderByDesc('checking_ke')
            ->orderByDesc('id')
            ->first();

        if (!$ordersheet) {
            return response()->json(['success' => true, 'found' => false]);
        }

        // $lastTimbangan = $ordersheet->timbangans->first();
        $lastTimbangan = $ordersheet->timbangans
            ->first(fn($t) => (float) $t->rasio_batas_beban_min > 0
                && (float) $t->rasio_batas_beban_max > 0);

        return response()->json([
            'success'           => true,
            'found'             => true,
            'tipe_asal'         => $ordersheet->Line ? 'sewing' : ($ordersheet->Subcon ? 'subcon' : null),
            'line'              => $ordersheet->Line,
            'subcon'            => $ordersheet->Subcon,
            'moc'               => $ordersheet->PCS, // isi per karton
            'carton_weight_std' => $ordersheet->Carton_weight_std,
            'pcs_weight_std'    => $ordersheet->Pcs_weight_std,
            'rasio_min'         => $lastTimbangan->rasio_batas_beban_min ?? null,
            'rasio_max'         => $lastTimbangan->rasio_batas_beban_max ?? null,
        ]);
    }
}
