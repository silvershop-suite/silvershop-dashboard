<div class="ssd-kpi">
    <div class="ssd-kpi__label">$Label</div>
    <div class="ssd-kpi__value">$MetricValue</div>
    <% if $HasSparkline %>
        <div class="ssd-chart ssd-chart--spark ssd-kpi__spark">
            <canvas class="ssd-chart__canvas"></canvas>
            <script type="application/json" class="ssd-chart__data">$ChartData</script>
        </div>
    <% end_if %>
    <% if $HasDelta %>
        <span class="ssd-kpi__pill ssd-kpi__pill--{$DeltaBadge}">$DeltaLabel</span>
    <% else_if $NotePill %>
        <span class="ssd-kpi__pill ssd-kpi__pill--{$NotePillKind}">$NotePill</span>
    <% else %>
        <span class="ssd-kpi__pill ssd-kpi__pill--empty">&mdash;</span>
    <% end_if %>
    <% if $SubLabel %><div class="ssd-kpi__sub">$SubLabel</div><% end_if %>
</div>
