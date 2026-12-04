@can('inventorypartnumbercategory01.edit')
    <a href="{{url('inventorypartnumbercategory01/' . $id. '/edit')}}" data-toggle="tooltip" data-placement="top"
       title="Modificar Registro" class="btn waves-effect waves-light btn-outline-info btn-sm ml-2 mr-2">
        @include('buttons.edit')
    </a>
@endcan

