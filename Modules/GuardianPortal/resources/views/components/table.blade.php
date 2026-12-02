{{--
    Data table that turns into a stack of cards on phones.

        <x-gp::table :title="...">
            <x-slot:head><th>Name</th><th>Amount</th></x-slot:head>
            <tr><td data-primary>Name</td><td data-label="Amount">10</td>
                <td class="cell-actions">...</td></tr>
        </x-gp::table>

    On a phone the header row is hidden and every <td> prints its data-label
    in front of its value. `data-primary` makes a cell the card's title;
    `.cell-actions` makes a full-width action area with no label.
--}}
@props(['title' => null])
<div class="table-card">
    @if($title)<h2 class="card-title">{{ $title }}</h2>@endif
    <div class="table-scroll">
        <table {{ $attributes->class(['gp-table']) }}>
            @isset($head)<thead><tr>{{ $head }}</tr></thead>@endisset
            <tbody>{{ $slot }}</tbody>
        </table>
    </div>
</div>
