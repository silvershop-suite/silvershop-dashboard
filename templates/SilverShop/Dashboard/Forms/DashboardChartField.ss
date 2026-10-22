<div class="ssd-chart ssd-chart--$ChartType">
    <canvas class="ssd-chart__canvas"></canvas>
    <script type="application/json" class="ssd-chart__data">$ChartData</script>
    <% if $HasData %>
        <table class="ssd-table ssd-chart__fallback">
            <tbody>
                <% loop $FallbackRows %>
                    <tr>
                        <th scope="row">$Label</th>
                        <td class="ssd-num">$Value</td>
                    </tr>
                <% end_loop %>
            </tbody>
        </table>
    <% else %>
        <p class="ssd-chart__empty">$EmptyText</p>
    <% end_if %>
</div>
