{{--
    An empty list (10.B.3): what is going on and the next step, inside an x-admin.table.
    <x-admin.empty-row colspan="6" icon="gift" title="No add-ons yet" text="…" action="Add the first add-on" :url="route(…)" />
    `clear` = the list's address without its search / filters (a "Clear filters" button). Outside a table use
    x-admin.empty-state.
--}}
@props(['colspan', 'icon' => 'inbox', 'title', 'text' => null, 'action' => null, 'url' => null, 'clear' => null])

<tr>
    <td colspan="{{ $colspan }}">
        <x-admin.empty-state :icon="$icon" :title="$title" :text="$text" :action="$action" :url="$url" :clear="$clear" />
    </td>
</tr>
