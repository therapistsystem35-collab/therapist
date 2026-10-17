@php($statePath = $getStatePath())
<div class="blog-inline-thumb" x-data="{ path: @js($statePath) }">
    <template x-if="$wire.$get(path + '.preview')">
        <img class="blog-inline-thumb__img" x-bind:src="$wire.$get(path + '.preview')" alt="" width="240" height="135" loading="lazy">
    </template>
</div>
