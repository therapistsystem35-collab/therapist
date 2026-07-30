<x-laralcn.sidebar.menu-badge
    wire:poll.15s="refresh"
    color="danger"
    @class(['hidden' => $count <= 0])
>{{ $count }}</x-laralcn.sidebar.menu-badge>
