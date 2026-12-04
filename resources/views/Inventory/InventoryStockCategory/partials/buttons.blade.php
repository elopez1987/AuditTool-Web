@can('inventorystockcategories.edit')
    <a href="{{url('inventorystockcategories/' . $id. '/edit')}}" data-toggle="tooltip" data-placement="top"
       title="Modificar Registro" class="btn waves-effect waves-light btn-outline-info btn-sm ml-2 mr-2">
        @include('buttons.edit')
    </a>
@endcan

