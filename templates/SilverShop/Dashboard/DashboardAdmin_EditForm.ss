<%-- The dashboard EditForm without LeftAndMain's own north toolbar: the breadcrumb + the date-range /
    compare control live in the fixed section header (DashboardAdmin_Content.ss), so the form is just the
    scrollable panel grid — no duplicate header, no empty actions bar. --%>
<% if $IncludeFormTag %>
<form $FormAttributes data-layout-type="border">
<% end_if %>
    <div class="panel panel--padded panel--scrollable flexbox-area-grow <% if not $Fields.hasTabset %>cms-panel-padded<% end_if %>">
        <% if $Message %>
            <p id="{$FormName}_error" class="alert $AlertType">$Message</p>
        <% else %>
            <p id="{$FormName}_error" class="alert $AlertType" style="display: none"></p>
        <% end_if %>

        <fieldset>
            <% if $Legend %><legend>$Legend</legend><% end_if %>
            <% loop $Fields %>
                $FieldHolder
            <% end_loop %>
            <div class="clear"><!-- --></div>
        </fieldset>
    </div>
<% if $IncludeFormTag %>
</form>
<% end_if %>
