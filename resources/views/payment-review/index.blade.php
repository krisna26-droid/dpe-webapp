@extends('layouts.dashboard')
@section('title', 'Review Pembayaran')
@section('heading', 'Review Pembayaran')
@section('description', 'Periksa dan validasi bukti pembayaran siswa sesuai akses cabang Anda.')
@push('head')
    @include('student.portal._head')
@endpush
@section('content')
    @php($detailRoute = $role === 'admin' ? 'admin.payments.review.show' : 'superadmin.payment-review.show')
    <div class="dpe-portal-actions dpe-portal-spaced"><a class="dpe-dashboard-button dpe-dashboard-button--outline" href="{{ route($role.'.monthly-charges.index') }}">Kembali ke Tagihan Bulanan</a></div>
    <article class="dpe-dashboard-card dpe-portal-spaced">
        <div class="dpe-dashboard-card__body"><form method="GET" class="dpe-portal-filter" data-teacher-options-url="{{ route($role.'.payment-review.teacher-options') }}">
            <div class="dpe-dashboard-field"><label for="payment-status">Status</label><select id="payment-status" name="status">@foreach (['pending' => 'Menunggu Validasi', 'approved' => 'Tervalidasi', 'rejected' => 'Ditolak', 'all' => 'Semua Status'] as $code => $label)<option value="{{ $code }}" @selected($status === $code)>{{ $label }}</option>@endforeach</select></div>
            <div class="dpe-dashboard-field"><label for="payment-student">Nama siswa</label><input id="payment-student" name="q" type="search" maxlength="100" value="{{ $search }}" placeholder="Cari siswa"></div>
            <div class="dpe-dashboard-field">
                <label for="payment-branch">Cabang</label>
                <select id="payment-branch" name="branch_id">
                    <option value="">Semua cabang</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="dpe-dashboard-field">
                <label for="payment-teacher">Guru</label>
                <select id="payment-teacher" name="teacher_filter_id">
                    <option value="">Semua guru</option>
                    @foreach ($teachers as $teacher)
                        <option value="{{ $teacher->id }}" @selected($teacherId === $teacher->id)>{{ $teacher->user->full_name }} · {{ $teacher->user->username }}</option>
                    @endforeach
                </select>
                <small data-teacher-options-status role="status" hidden>Daftar guru belum dapat dimuat. Pilih cabang kembali.</small>
            </div>
            <div class="dpe-portal-actions"><button class="dpe-dashboard-button dpe-dashboard-button--primary" type="submit">Tampilkan</button><a class="dpe-dashboard-button dpe-dashboard-button--outline" href="{{ route($role.'.payment-review.index') }}">Reset</a></div>
        </form></div>
    </article>
    <article class="dpe-dashboard-card">
        <header class="dpe-dashboard-card__head"><div><h2>Bukti pembayaran</h2><p>Periksa gambar, siswa, cabang, dan bulan sebelum memutuskan.</p></div></header>
        @if ($proofs->isEmpty())
            <x-dashboard.empty title="Belum ada bukti sesuai filter" message="Bukti yang dikirim melalui portal siswa akan masuk ke antrean ini." icon="wallet" />
        @else
            <div class="dpe-dashboard-table-wrap" data-list-position="review_list" data-scroll-fragment="payment-review-scroll-"><table class="dpe-dashboard-table dpe-portal-table"><thead><tr><th>Siswa / Bulan</th><th>Status</th><th>Cabang / Dikirim</th><th>Aksi</th></tr></thead><tbody>
                @foreach ($proofs as $proof)
                    <tr id="payment-review-{{ $proof->id }}">
                        <td><strong>{{ $proof->charge?->student?->full_name }}</strong><small>{{ $proof->charge?->charge_month?->locale('id')->translatedFormat('F Y') }}</small></td>
                        <td><x-dashboard.status :status="$proof->status" :label="\App\Services\PortalPaymentService::LABELS[$proof->status] ?? 'Perlu Pemeriksaan Admin'" /></td>
                        <td>{{ $proof->charge?->branch?->name }}<small>{{ $proof->submitted_at?->format('d M Y H:i') }}</small></td>
                        <td><a class="dpe-dashboard-button dpe-dashboard-button--outline" href="{{ route($detailRoute, [$proof, 'review_list' => $reviewList]) }}" data-list-detail>Periksa Bukti</a></td>
                    </tr>
                @endforeach
            </tbody></table></div>
            <x-dashboard.pagination :paginator="$proofs" />
        @endif
    </article>
@endsection

@push('scripts')
    <script src="{{ asset('assets/dpe/list-position.js') }}?v={{ filemtime(public_path('assets/dpe/list-position.js')) }}" defer></script>
    <script src="{{ asset('assets/dpe/payment-teacher-filter.js') }}?v={{ filemtime(public_path('assets/dpe/payment-teacher-filter.js')) }}" defer></script>
@endpush

