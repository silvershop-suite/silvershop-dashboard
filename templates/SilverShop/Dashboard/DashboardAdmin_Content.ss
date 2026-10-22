<%-- Dashboard content region.

    A bare LeftAndMain renders its EditForm straight into `.cms-content` (default LeftAndMain_Content.ss),
    which is `display:block`, so a tall form grows to its natural height and the whole PAGE scrolls — the
    left menu scrolls away with it. ModelAdmin avoids this by wrapping the form in a flex scroll region;
    we mirror that structure so only the content scrolls and the menu stays put:

      .cms-content          — fill-height ⇒ display:flex; flex-direction:column (fills the viewport)
        .cms-content-header — fixed top bar: section title + the date-range / compare control (GET form)
        .cms-content-fields — flex-grow + overflow-y:auto ⇒ the single scroll region
          .cms-content-view — holds the EditForm (its own header is suppressed in DashboardAdmin_EditForm.ss)
--%>
<div class="cms-content fill-height flexbox-area-grow center ssd-dashboard $BaseCSSClasses" data-layout-type="border" data-pjax-fragment="Content">

    <div class="cms-content-header north">
        <div class="cms-content-header-info vertical-align-items flexbox-area-grow">
            <div class="breadcrumbs-wrapper">
                <span class="crumb last">$SectionTitle</span>
            </div>
        </div>

        <div class="cms-content-header-tabs ssd-controls-wrapper">
            <form class="ssd-controls" method="get" action="$Link">
                <label class="ssd-controls__label" for="ssd-range"><%t SilverShop\Dashboard\DashboardAdmin.PERIOD 'Period' %></label>
                <select class="ssd-controls__select" id="ssd-range" name="range" data-ssd-range>
                    <% loop $RangeOptions %>
                        <option value="$Value"<% if $Selected %> selected<% end_if %>>$Label</option>
                    <% end_loop %>
                </select>
                <span class="ssd-controls__custom" data-ssd-custom<% if not $IsCustomRange %> hidden<% end_if %>>
                    <input type="date" class="ssd-controls__date" name="from" value="$FromDate.ATT" aria-label="<%t SilverShop\Dashboard\DashboardAdmin.FROM 'From date' %>">
                    <span class="ssd-controls__sep">&ndash;</span>
                    <input type="date" class="ssd-controls__date" name="to" value="$ToDate.ATT" aria-label="<%t SilverShop\Dashboard\DashboardAdmin.TO 'To date' %>">
                </span>
                <label class="ssd-controls__compare">
                    <%-- Hidden 0 before the checkbox so unchecking submits compare=0 (an unchecked box
                         sends nothing, and compare defaults on) — the later checkbox wins when checked. --%>
                    <input type="hidden" name="compare" value="0">
                    <input type="checkbox" name="compare" value="1"<% if $IsCompare %> checked<% end_if %>>
                    <%t SilverShop\Dashboard\DashboardAdmin.COMPARE 'Compare to previous' %>
                </label>
                <button type="submit" class="btn btn-primary ssd-controls__apply"><%t SilverShop\Dashboard\DashboardAdmin.APPLY 'Apply' %></button>
            </form>
        </div>
    </div>

    <div class="cms-content-fields center fill-height flexbox-area-grow" data-layout-type="border">
        $Tools

        <div class="cms-content-view">
            $EditForm
        </div>
    </div>
</div>
