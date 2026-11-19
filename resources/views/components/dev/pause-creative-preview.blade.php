@props(['imageUrl', 'label', 'fillColor'])

<div class="pause-creative-frame" style="--pause-creative-fill: {{ $fillColor }}">
    <img src="{{ $imageUrl }}" alt="{{ $label }}" loading="lazy" class="pause-creative-artwork">
    <div class="pause-creative-content" aria-hidden="true">
        <div class="pause-creative-thumbnail pause-creative-sample-thumbnail"></div>
    </div>
</div>
