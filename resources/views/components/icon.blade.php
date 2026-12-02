@props(['name'=>'box'])
<svg {{ $attributes->class('icon')->merge(['width' => 20, 'height' => 20]) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
@switch($name)
@case('leaf')<path d="M20 4c-8-2-16 2-15 9 1 6 9 7 13 1 2-3 2-7 2-10Z"/><path d="M3 21 15 9M9 15v-5M13 11h5"/>@break
@case('dashboard')<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="11" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="18" width="7" height="3" rx="1"/>@break
@case('in')<path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/>@break
@case('out')<path d="M12 16V3m-5 5 5-5 5 5M4 16v4h16v-4"/>@break
@case('wallet')<path d="M20 8V5H4a2 2 0 0 0 0 4h16v11H4a2 2 0 0 1-2-2V7m18 5h-5v5h5"/><path d="M17 14.5h.01"/>@break
@case('chart')<path d="M4 3v17h17M8 15l4-5 4 2 5-8"/>@break
@case('users')<circle cx="9" cy="7" r="3"/><path d="M3 20v-3a6 6 0 0 1 12 0v3M17 4a3 3 0 0 1 0 6m1 4a5 5 0 0 1 3 5"/>@break
@case('calendar')<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 11h18m-13 4h.01M12 15h.01M16 15h.01"/>@break
@case('settings')<path d="m10 3-1 3-3 1-2 3 1 3-1 3 3 2 3 1 1 2h3l1-3 3-1 2-3-1-3 1-3-3-2-3-1-1-2h-3Z"/><circle cx="12" cy="12" r="3"/>@break
@case('plus')<path d="M12 5v14M5 12h14"/>@break
@case('arrow')<path d="M5 12h14m-5-5 5 5-5 5"/>@break
@case('chevron')<path d="m9 5 7 7-7 7"/>@break
@case('print')<path d="M7 8V3h10v5M7 17H3V9h18v8h-4M7 14h10v7H7Z"/>@break
@case('download')<path d="M12 3v12m-5-5 5 5 5-5M4 17v4h16v-4"/>@break
@case('menu')<path d="M4 6h16M4 12h16M4 18h16"/>@break
@case('more')<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>@break
@case('search')<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>@break
@case('star')<path d="m12 3 2.8 5.7 6.3.9-4.5 4.4 1.1 6.3-5.7-3-5.7 3 1.1-6.3L3.2 9.6l6.3-.9L12 3Z"/>@break
@case('check')<path d="m5 12 4 4L20 5"/>@break
@case('clock')<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>@break
@case('edit')<path d="m15 4 5 5M4 20l4-1L20 7a2 2 0 0 0-4-4L4 15l-1 6Z"/>@break
@case('close')<path d="m6 6 12 12M18 6 6 18"/>@break
@case('trash')<path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/>@break
@case('logout')<path d="M9 3H3v18h6m4-14 5 5-5 5M8 12h13"/>@break
@default<path d="m12 3 9 5v9l-9 5-9-5V8l9-5Zm-9 5 9 5 9-5M12 13v9M7 5.5l9 5"/>
@endswitch
</svg>
