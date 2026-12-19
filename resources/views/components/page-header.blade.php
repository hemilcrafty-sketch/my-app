@props(['title', 'subtitle' => null, 'icon' => 'fas fa-layer-group'])

<div class="ui-page-hero mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="ui-hero-icon">
                <i class="{{ $icon }}"></i>
            </div>
            <div>
                <h4 class="ui-hero-title mb-1">{{ $title }}</h4>
                @if($subtitle)
                    <p class="ui-hero-subtitle mb-0">{{ $subtitle }}</p>
                @endif
            </div>
        </div>
        @if(isset($actions))
            <div class="d-flex align-items-center gap-2">
                {{ $actions }}
            </div>
        @endif
    </div>
</div>
