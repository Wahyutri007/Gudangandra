@props(['rows','head'])
<div class="table-wrap">
    <table class="report-table responsive-table">
        <thead><tr>@foreach($head as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
        <tbody>@foreach($rows as $row)<tr>@foreach($row as $value)<td data-label="{{ $head[$loop->index] }}" @class(['numeric'=>$loop->index>=3])>@if($loop->index>=3)@rupiah($value)@else{{ $value??'—' }}@endif</td>@endforeach</tr>@endforeach</tbody>
    </table>
</div>
