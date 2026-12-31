@php
    [$photos, $others] = $list->partition(fn ($f) => $prints[$f->id]['photo'] !== null);
@endphp
@if ($list->isEmpty())
  <span style="color:#64748b">Tidak ada lampiran</span>
@endif
@if ($photos->isNotEmpty())
  <div class="files">
    @foreach ($photos as $f)
      <figure><img src="{{ $prints[$f->id]['photo'] }}" alt="">{{ $f->description ?: $f->file_name }}</figure>
    @endforeach
  </div>
@endif
@foreach ($others as $f)
  <div style="overflow-wrap:anywhere"><b>{{ $f->file_name }}</b> ({{ $prints[$f->id]['note'] }}){{ $f->description ? ' — '.$f->description : '' }}</div>
@endforeach
