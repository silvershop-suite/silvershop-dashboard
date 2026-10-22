<% if $HasRows %>
    <div class="ssd-list-wrap">
        <table class="ssd-list">
            <thead>
                <tr>
                    <% loop $HeaderColumns %>
                        <th class="<% if $RightAlign %>ssd-list__cell--right<% end_if %>">$Title</th>
                    <% end_loop %>
                </tr>
            </thead>
            <tbody>
                <% loop $Rows %>
                    <tr class="<% if $Link %>ssd-list__row ssd-list__row--link<% else %>ssd-list__row<% end_if %>">
                        <% loop $Cells %>
                            <td class="<% if $RightAlign %>ssd-list__cell--right<% end_if %>">
                                <% if $IsBadge %>
                                    <span class="ssd-list__badge ssd-list__badge--$BadgeVariant">$Value</span>
                                <% else_if $IsFirst && $Up.Link %>
                                    <a href="$Up.Link.ATT" class="ssd-list__link">$Value</a>
                                <% else %>
                                    $Value
                                <% end_if %>
                            </td>
                        <% end_loop %>
                    </tr>
                <% end_loop %>
            </tbody>
        </table>
    </div>
<% else %>
    <p class="ssd-list__empty">$EmptyText</p>
<% end_if %>
