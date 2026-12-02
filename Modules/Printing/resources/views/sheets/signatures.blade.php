{{-- A row of signature lines. Needs $labels (1 to 3 captions). --}}
@php $n = count($labels); $w = (int) floor((100 - 8 * ($n - 1)) / $n); @endphp
<table class="sign">
    <tr>
        @foreach($labels as $label)
            <td class="gap" style="width:{{ $w }}%"></td>
            @if(! $loop->last)<td class="sp gap"></td>@endif
        @endforeach
    </tr>
    <tr>
        @foreach($labels as $label)
            <td class="sg" style="width:{{ $w }}%">{{ $label }}</td>
            @if(! $loop->last)<td class="sp"></td>@endif
        @endforeach
    </tr>
</table>
