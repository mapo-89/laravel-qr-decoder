<svg class="locale-flag" viewBox="0 0 32 24" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">
@if($locale === 'de')
    <path fill="#000" d="M0 0h32v8H0z"/>
    <path fill="#DD0000" d="M0 8h32v8H0z"/>
    <path fill="#FFCE00" d="M0 16h32v8H0z"/>
@else
    <rect width="32" height="24" fill="#012169"/>
    <path d="M0 0l32 24M32 0L0 24" stroke="#fff" stroke-width="5"/>
    <path d="M0 0l32 24M32 0L0 24" stroke="#C8102E" stroke-width="2"/>
    <path d="M16 0v24M0 12h32" stroke="#fff" stroke-width="8"/>
    <path d="M16 0v24M0 12h32" stroke="#C8102E" stroke-width="4.5"/>
@endif
</svg>
