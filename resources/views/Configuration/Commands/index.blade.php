@extends('layouts.app')

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    Comandos del sistema.
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-10">
                            <table id="table-logs"
                                   class="table table-bordered  table-hover table-condensed tablegeneral">
                                <thead>
                                <tr>
                                    <th >Evento</th>
                                    <th >Ejecutar</th>
                                    <th >Centro de distribución</th>
                                </tr>
                                </thead>
                                <tbody>
                                <tr>
                                    <td class="font-12"> Limpiar sistama</td>
                                    <td>
                                        <x-maintenance-action :action="url('clearcachesystem')">
                                            <i class="mdi mdi-settings font-16"></i>
                                        </x-maintenance-action>
                                    </td>
                                    <td>General</td>
                                </tr>
                                <tr>
                                    <td class="font-12"> Limpiar tabla de log de webservice</td>
                                    <td>
                                        <x-maintenance-action :action="url('cleartablelogwebservice')">
                                            <i class="mdi mdi-settings font-16"></i>
                                        </x-maintenance-action>
                                    </td>
                                    <td>General</td>
                                </tr>
                                <tr>
                                    <td class="font-12"> Eliminar usuarios sin inicio de sesion.</td>
                                    <td>
                                        <x-maintenance-action :action="url('deleteusers')">
                                            <i class="mdi mdi-settings font-16"></i>
                                        </x-maintenance-action>
                                    </td>
                                    <td>General</td>
                                </tr>
                                <tr>
                                    <td class="font-12"> Cancelar recibos programados.</td>
                                    <td>
                                        <x-maintenance-action :action="url('clearReceiptAsn')">
                                            <i class="mdi mdi-settings font-16"></i>
                                        </x-maintenance-action>
                                    </td>
                                    <td>General</td>
                                </tr>
                                <tr>
                                    <td class="font-12">Crear UUID a Usuario</td>
                                    <td>
                                        <x-maintenance-action :action="url('createuuidtouser')">
                                            <i class="mdi mdi-settings font-16"></i>
                                        </x-maintenance-action>
                                    </td>
                                    <td>Administración de Sistema</td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

@endsection


@section('css')

@endsection


@section('script')
    <script>
        var oTable = $(".tablegeneral").DataTable({
            "paging": true,
            "searching": true,
            "ordering": true,
            "serverSide": false,
            'colReorder': true,
            "dom": '<"row mb-3"<"col-sm-4"B><"col-sm-4 d-flex justify-content-center"l><"col-sm-4 d-flex justify-content-end"f>>rt<"row"<"col-sm-5"i><"col-sm-7"p>>',
            "lengthMenu": [[30, 50, 100, 150, 200, 250, -1], [30, 50, 100, 150, 200, 250, "Todos"]],

            buttons: [
                {
                    "extend": "colvis",
                    "text": "<img src=\"{{asset('/pics/adbuscar.png')}}\"  alt=''><span> Mostar/Ocultar</span>",
                    "className": "btn btn-outline-info btn-md  btn-bold",
                    columns: ':not(:first):not(:last)'
                },
                {
                    "extend": "csv",
                    "text": "<img src=\"{{asset('/ico/csv.png')}}\"  alt='' class='img-16'><span> Csv</span>",
                    "className": "btn btn-outline-info btn-md  btn-bold",
                },
                {
                    "extend": "excel",
                    "text": "<img src=\"{{asset('/pics/adexportar.png')}}\"  alt=''><span> Excel</span>",
                    "className": "btn btn-outline-info btn-md  btn-bold",
                }
            ],


            language: {
                "decimal": "",
                "emptyTable": "No hay información",
                "info": "Mostrando _START_ a _END_ de _TOTAL_ Entradas",
                "infoEmpty": "Mostrando 0 to 0 of 0 Entradas",
                "infoFiltered": "(Filtrado de _MAX_ total entradas)",
                "infoPostFix": "",
                "thousands": ",",
                "lengthMenu": "Mostrar _MENU_ Entradas",
                "loadingRecords": "Cargando...",
                "processing": "Procesando...",
                "search": "Buscar:",
                "zeroRecords": "Sin resultados encontrados",
                "paginate": {
                    "first": "Primero",
                    "last": "Ultimo",
                    "next": "Siguiente",
                    "previous": "Anterior"
                }
            },
        });
    </script>
@endsection
