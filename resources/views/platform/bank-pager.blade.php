@if($page->hasPages())
<nav aria-label="Results" class="row">
    @if($page->previousPageUrl())<a href="{{ $page->previousPageUrl() }}">Previous</a>@endif
    <span>Page {{ $page->currentPage() }}</span>
    @if($page->nextPageUrl())<a href="{{ $page->nextPageUrl() }}">Next</a>@endif
</nav>
@endif
