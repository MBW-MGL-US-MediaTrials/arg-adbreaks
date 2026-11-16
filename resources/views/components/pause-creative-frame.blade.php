@props([
    'pauseCreative',
    'content',
])

{{--
    The composed pause Creative (decision 0010): a 16:9 frame with the pause Creative artwork at full height on the right, its fill colour
    on the left, and the watched Content's thumbnail box. creative-schedule.js moves it into the player, fills in the time left and shows it.
--}}
<div
    data-pause-creative
    data-content-duration="{{ $content['duration_seconds'] }}"
    hidden
    {{ $attributes->class('pause-creative') }}
>
    <div class="pause-creative-frame" style="--pause-creative-fill: {{ $pauseCreative['fill_color'] }}">
        <img src="{{ $pauseCreative['image_url'] }}" alt="{{ $pauseCreative['label'] }}" class="pause-creative-artwork">

        <div class="pause-creative-content">
            @if ($content['thumbnail_url'])
                <img src="{{ $content['thumbnail_url'] }}" alt="" class="pause-creative-thumbnail">
            @endif

            <div class="pause-creative-details">
                <button type="button" data-pause-creative-resume class="pause-creative-resume">
                    <svg viewBox="0 0 64 64" aria-hidden="true"><circle cx="32" cy="32" r="32" fill="#fff" /><path d="M24 17.5v29l23.5-14.5z" fill="#000" /></svg>
                    <span class="sr-only">Resume {{ $content['title'] }}</span>
                </button>
                <p class="pause-creative-text">
                    <span class="pause-creative-title">{{ $content['title'] }}</span>
                    <span data-pause-creative-time-left class="pause-creative-time-left"></span>
                </p>
            </div>

            <div class="pause-creative-progress" aria-hidden="true">
                <div data-pause-creative-progress class="pause-creative-progress-watched"></div>
            </div>
        </div>
    </div>
</div>
