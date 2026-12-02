@props(['title','description'=>''])
<div class="page-header"><div class="page-heading"><h1>{{ $title }}</h1>@if($description)<p>{{ $description }}</p>@endif</div><div class="row page-actions">{{ $slot }}</div></div>
