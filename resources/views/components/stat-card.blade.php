@props(['label', 'value', 'icon' => 'fas fa-chart-line', 'tone' => 'indigo'])

<div class="ui-stat-card ui-stat-{{ $tone }}">
    <div class="d-flex justify-content-between align-items-start">
        <div>
            <div class="ui-stat-label">{{ $label }}</div>
            <div class="ui-stat-value">{{ $value }}</div>
        </div>
        <div class="ui-stat-icon">
            <i class="{{ $icon }}"></i>
        </div>
    </div>
</div>
