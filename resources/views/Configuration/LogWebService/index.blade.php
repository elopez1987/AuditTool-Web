@extends('layouts.app')

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    Monitor de WebService
                </div>
                <div class="card-body">
                    <form method="GET" action="{{ route('webservicelog.index') }}" id="search" role="form">
                        <div class="row">
                            <div class="col-md-12">
                                @include('buttons.search')
                                <a href="{{route('home')}}">
                                    @include('buttons.cancel')
                                </a>
                            </div>
                        </div>
                        <hr class="mb-3">
                        <div class="row">
                            <div class="col-lg-2 col-md-6 col-sm-12">
                                <div class="form-group">
                                    <label for="reference">Referencia</label>
                                    <input type="text" class="form-control" id="reference" name="reference"
                                           value="{{ $filters['reference'] ?? '' }}">
                                </div>
                            </div>
                            <div class="col-lg-3 col-md-6 col-sm-12">
                                <div class="form-group">
                                    <label for="servicename">Servicio</label>
                                    <input type="text" class="form-control" id="servicename" name="servicename"
                                           value="{{ $filters['servicename'] ?? '' }}">
                                </div>
                            </div>
                            <div class="col-lg-2 col-md-6 col-sm-12">
                                <div class="form-group">
                                    <label for="code">Código</label>
                                    <input type="text" class="form-control" id="code" name="code"
                                           value="{{ $filters['code'] ?? '' }}">
                                </div>
                            </div>
                            <div class="col-lg-2 col-md-6 col-sm-12">
                                <div class="form-group">
                                    <label for="date_in">Fecha inicial</label>
                                    <input type="date" class="form-control" id="date_in" name="date_in"
                                           value="{{ $filters['date_in'] ?? '' }}">
                                </div>
                            </div>
                            <div class="col-lg-2 col-md-6 col-sm-12">
                                <div class="form-group">
                                    <label for="date_out">Fecha final</label>
                                    <input type="date" class="form-control" id="date_out" name="date_out"
                                           value="{{ $filters['date_out'] ?? '' }}">
                                </div>
                            </div>
                        </div>
                    </form>
                    <div class="row">
                        <div class="col-12">
                            <table id="table-logs" class="table table-bordered  table-condensed table-hover">
                                <thead>
                                <tr>
                                    <th>Referencia</th>
                                    <th>Servicio</th>
                                    <th>Código</th>
                                    <th>Mensaje</th>
                                    <th>Tipo</th>
                                    <th>Evento</th>
                                    <th>F.Creación</th>
                                    <th>Opciones</th>
                                </tr>
                                </thead>
                            </table>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-lg-6">
                            <hr class="mt-3">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

@endsection


@section('css')
    <link rel="stylesheet"
          href="{{asset('/theme/assets/libs/bootstrap-datepicker/dist/css/bootstrap-datepicker.min.css')}}">
@endsection


@section('script')
    <script src="{{asset('/theme/assets/libs/moment/moment.js')}}"></script>
    <script src="{{asset('/theme/assets/libs/bootstrap-datepicker/dist/js/bootstrap-datepicker.min.js')}}"></script>
    <script>
        jQuery('.mydatepicker').datepicker(
            {
                autoclose: true,
                orientation: 'bottom',
                format: 'yyyy-mm-dd',
            }
        );
    </script>
    @include('Configuration.LogWebService.partials.table')
@endsection
