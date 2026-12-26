{{-- The media parts together, for a dashboard in the shop's own arrangement (dashboard/arranged). The design's own order is in dashboard/content. --}}
@php($media = (require base_path('themes/paywarr/data/media.php'))())
@include('media.words')
@include('media.todo')
@include('media.servers')
<div class="pd-part" id="pd-continue"></div><div class="pd-part" id="pd-playing"></div><div class="pd-part" id="pd-activity"></div><div class="pd-part" id="pd-titles"></div>
@include('media.community')
@include('media.later')
