<script>
    var oTable = $("#table-logs").DataTable({
        "paging": true,
        "searching": false,
        "ordering": true,
        "sScrollY": "500px",
        "serverSide": true,
        "ajax": {
            url: '{{ route('getDataLogsWs') }}',
            data: function (d) {
                d.reference = $('input[name=reference]').val();
                d.servicename = document.getElementById('servicename').value;
                d.code = document.getElementById('code').value;
                d.date_in = document.getElementById('date_in').value;
                d.date_out = document.getElementById('date_out').value;
            }
        },
        "columns": [
            {data: 'reference'},
            {data: 'servicename'},
            {data: 'code'},
            {data: 'message'},
            {data: 'type'},
            {data: 'value01'},
            {
                data: 'created_at',
                render: function (data, type, row) {
                    if (!data) return '';
                    if (type === 'display') {
                        return new Date(data).toLocaleString('es-MX', {
                            timeZone: 'America/Mexico_City',
                            day: '2-digit', month: '2-digit', year: 'numeric',
                            hour: '2-digit', minute: '2-digit', second: '2-digit',
                            hour12: false
                        });
                    }
                    return data; // para ordenar/filtrar usa el valor original
                }
            },
            {data: 'btn'}
        ],
        "dom": '<"row mb-3"<"col-sm-4"B><"col-sm-4 d-flex justify-content-center"l><"col-sm-4 d-flex justify-content-end"f>>rt<"row"<"col-sm-5"i><"col-sm-7"p>>',
        "lengthMenu": [[10, 20, 30, 50, 100, 150 - 1], [10, 20, 30, 50, 100, 150, "Todos"]],

        buttons: [
            {
                "extend": "colvis",
                "text": "<img src=\"{{asset('/pics/adbuscar.png')}}\"  alt=''><span  style='font-size: 11px;'> Mostar/Ocultar</span>",
                "className": "btn btn-outline-info btn-md  btn-bold",
                columns: ':not(:first):not(:last)'
            },
            {
                "extend": "copy",
                "text": "<img src=\"{{asset('/pics/adcopiar.png')}}\"  alt=''><span  style='font-size: 11px;'> Copiar</span>",
                "className": "btn btn-outline-info btn-md  btn-bold",
            },
            {
                "extend": "csv",
                "text": "<img src=\"{{asset('/ico/csv.png')}}\"  alt='' class='img-16'><span  style='font-size: 11px;'> Csv</span>",
                "className": "btn btn-outline-info btn-md  btn-bold",
            },
            {
                "extend": "excel",
                "text": "<img src=\"{{asset('/pics/adexportar.png')}}\"  alt=''><span  style='font-size: 11px;'> Excel</span>",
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
    const startDate = document.getElementById('date_in');
    const endDate = document.getElementById('date_out');

    startDate.addEventListener('change', function () {
        endDate.min = startDate.value;
    });
    endDate.min = startDate.value;

    document.getElementById('search').addEventListener('submit', function (e) {
        e.preventDefault();
        oTable.draw();
    });
</script>

