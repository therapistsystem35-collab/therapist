<x-laralcn.sidebar.menu-badge
    wire:poll.visible.120s="refresh"
    color="danger"
    @class(['hidden' => $count <= 0])
>{{ $count }}</x-laralcn.sidebar.menu-badge>
