{{-- Баннер из конструктора в списке админки: та же разметка, что ConstructedBanner.jsx (CSS — banner.css). --}}
@php
    $payload = $bannerService->constructorPayload($banner);
    $content = $payload['content']['ru'];
    $colors = $payload['colors'];
    $parts = preg_split('/(\*[^*]+\*)/u', (string) $content['headline'], -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
@endphp
<div class="jt-banner jt-banner--mobile"
     style="--jt-banner-bg-from:{{ $colors['bg_from'] }};--jt-banner-bg-to:{{ $colors['bg_to'] }};--jt-banner-title:{{ $colors['title'] }};--jt-banner-accent:{{ $colors['accent'] }};--jt-banner-text:{{ $colors['text'] }};--jt-banner-button-bg:{{ $colors['button_bg'] }};--jt-banner-button-text:{{ $colors['button_text'] }};">
    <div class="jt-banner__text">
        <p class="jt-banner__headline">@foreach ($parts as $part)@if (mb_strlen($part) > 2 && str_starts_with($part, '*') && str_ends_with($part, '*'))<span class="jt-banner__accent">{{ mb_substr($part, 1, -1) }}</span>@else{{ $part }}@endif @endforeach</p>
        @if ($content['text'])<p class="jt-banner__desc">{{ $content['text'] }}</p>@endif
        @if ($content['button'])<span class="jt-banner__button">{{ $content['button'] }}</span>@endif
    </div>
    @if ($payload['illustration'])
        <div class="jt-banner__art"><img src="{{ $payload['illustration'] }}" alt=""></div>
    @endif
</div>
