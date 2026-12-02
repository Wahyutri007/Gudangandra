@props(['label','value','note'=>'','icon'=>'wallet','negative'=>false])
<div class="card"><div class="stat-label"><span>{{ $label }}</span><span class="stat-icon"><x-icon :name="$icon"/></span></div><div @class(['stat-value','negative'=>$negative])>{{ $value }}</div>@if($note)<p class="stat-note">{{ $note }}</p>@endif</div>
