@if ($readiness)
    <article class="dpe-dashboard-card dpe-progress-spaced" id="report-readiness">
        <header class="dpe-dashboard-card__head"><div><h2>Kelengkapan laporan</h2><p>{{ $readiness['skillCount'] }} kategori, ringkasan perkembangan, Challenges, Teacher’s Message, dan target periode diperiksa sebelum laporan diselesaikan.</p></div><span class="dpe-dashboard-badge {{ $readiness['ready'] ? 'dpe-dashboard-badge--success' : 'dpe-dashboard-badge--warning' }}">{{ $readiness['ready'] ? 'Isi lengkap' : 'Perlu dilengkapi' }}</span></header>
        <div class="dpe-dashboard-card__body">
            @if ($readiness['errors'])<ul class="dpe-monthly-checklist">@foreach ($readiness['errors'] as $field => $message)@if ($field !== 'skills')<li>{{ $message }}</li>@endif
@endforeach</ul>@else<p>Isian wajib sudah lengkap.</p>@endif
            <p class="dpe-progress-help">{{ $readiness['videoCount'] }}{{ $readiness['targetReady'] ? ' / '.$monthlyReport->video_target : '' }} video tercatat. {{ $readiness['videoShortage'] > 0 ? 'Target belum tercapai. Laporan tetap bisa diselesaikan jika target video belum tercapai.' : 'Jumlah video dipakai untuk pemantauan target.' }}</p>
            @if (! $readiness['targetReady'])<p class="dpe-progress-help">Target video periode ini perlu diperiksa oleh Super Admin.</p>@endif
            <a class="dpe-dashboard-button dpe-dashboard-button--outline" href="{{ route($progressBase.'.edit', $monthlyReport) }}">{{ in_array($monthlyReport->status, ['draft', 'revision'], true) ? 'Lengkapi perkembangan & pesan' : 'Lihat perkembangan tersimpan' }}</a>
        </div>
    </article>
@endif
