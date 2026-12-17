<script>
    var oTable = $("#table-receipts").DataTable({
        "paging": true,
        "searching": false,
        "ordering": true,
        "sScrollY": "400px",
        "serverSide": true,
        "sScrollX": true,
        "processing": true,
        "responsive": true,
        "colReorder": true,
        "stateSave": true,
        "stateDuration": 0,
        "ajax": {
            url: 'getDataAsns',
            data: function (d) {
                d.shipmentid = $('input[name=shipmentid]').val();
                d.statusid = $('select[name=statusid]').val();
                d.warehouseid = $('select[name=warehouseid]').val();
            }
        },
        order: [[2, 'desc']],
        "columns": [
            {data: 'center.description', name: 'center.description'},
            {data: 'warehouse.name', name: 'warehouse.name'},
            {data: 'workday'},
            {data: 'shipmentid'},
            {data: 'provider.name', name: 'provider.name'},
            {data: 'operator.name', name: 'operator.name'},
            {
                data: 'status.name',
                name: 'status.name',
                render: function (data, type, row) {
                    if (type !== 'display') {
                        return data;
                    }

                    const color = (row.status && row.status.auxiliary01) ? row.status.auxiliary01 : '#e9ecef';
                    const name  = $('<div>').text(data ?? '').html(); // escapa HTML

                    return `<span style="
                    display: inline-block;
                    padding: 4px 10px;
                    border-radius: 8px;
                    font-size: 10px !important;
                    font-weight: 400;
                    line-height: 1.2;
                    white-space: nowrap;
                    background-color: ${color};
                    color: black;">${name}</span>`;
                }
            },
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
            {data: 'btn'},
        ],
        "columnDefs": [
            {"width": "280px", "targets": 0},
            {"width": "280px", "targets": 1},
            {"width": "250px", "targets": 2},
            {"width": "250px", "targets": 3},
            {"width": "350px", "targets": 4},
            {"width": "380px", "targets": 5},
            {"width": "250px", "targets": 6},
            {"width": "250px", "targets": 7},
            {"width": "250px", "targets": 8},
        ],

        "dom": '<"row mb-3"<"col-sm-4"B><"col-sm-4 d-flex justify-content-center"l><"col-sm-4 d-flex justify-content-end"f>>rt<"row"<"col-sm-5"i><"col-sm-7"p>>',
        "lengthMenu": [[10, 25, 50, 100], [10, 25, 50, 100]],

        buttons: [
            {
                "extend": "colvis",
                "text": "<img src=\"{{asset('/pics/adbuscar.png')}}\"  alt='' class='img-16 ml-2 mr-2'><span> Mostar/Ocultar</span>",
                "className": "btn btn-outline-info btn-md  btn-bold",
                columns: ':not(:first):not(:last)'
            },
            {
                "extend": "copy",
                "text": "<img src=\"{{asset('/pics/adcopiar.png')}}\"  alt='' class='img-16 ml-2 mr-2'><span> Copiar</span>",
                "className": "btn btn-outline-info btn-md  btn-bold",
            },
            {
                "extend": "csv",
                "text": "<img src=\"{{asset('/ico/csv.png')}}\"  alt='' class='img-16 ml-2 mr-2'><span> Csv</span>",
                "className": "btn btn-outline-info btn-md  btn-bold",
            },
            {
                "extend": "excel",
                "text": "<img src=\"{{asset('/pics/adexportar.png')}}\"  alt='' class='img-16 ml-2 mr-2'><span> Excel</span>",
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
            "processing": '<i class="fa fa-spinner fa-spin fa-4x fa-fw text-info"></i><span class="sr-only">Loading...</span> ',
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

    $('#search').on('submit', function (e) {
        oTable.draw();
        e.preventDefault();
    });
</script>

