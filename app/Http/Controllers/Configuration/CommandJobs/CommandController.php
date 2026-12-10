<?php

namespace App\Http\Controllers\Configuration\CommandJobs;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Artisan;

class CommandController extends Controller
{
    public function commandmenu()
    {
        return view('Configuration.Commands.index');
    }

    public function clearJobs()
    {
        Artisan::call('queue:clear');
        Artisan::call('queue:clear --queue=yms-app');
        Artisan::call('queue:clear --queue=yms-web');
        Artisan::call('queue:restart');

        return redirect()->back()->with(session()->flash('success', 'Proceso de Jobs ejecutado con exito.'));
    }

    public function clear_failed_jobs()
    {
        Artisan::call('queue:flush');

        return redirect()->back()->with(session()->flash('success', 'Proceso de Jobs ejecutado con exito.'));
    }

    public function clearcachesystem()
    {
        Artisan::call('config:clear');
        Artisan::call('config:cache');
        Artisan::call('cache:clear');
        Artisan::call('optimize:clear');
        Artisan::call('queue:restart');

        return redirect()->back()->with(session()->flash('success', 'Proceso de limpieza de sistema terminado con éxito.'));
    }

    public function cleartablelogwebservice()
    {
        Artisan::call('command:deletehistlogwebservice');

        return redirect()->back()->with(session()->flash('success', 'Proceso terminado con éxito'));
    }

    public function deletelogwhatsapp()
    {
        Artisan::call('whatsapp:deletelog');

        return redirect()->back()->with(session()->flash('success', 'Limpieza de Logs de WhatsApp ejecutado con éxito.'));
    }

    public function deleteusers()
    {
        Artisan::call('system:deleteuser');

        return redirect()->back()->with(session()->flash('success', 'Proceso de borrado de usuarios sin inicio de sesión terminado con éxito.'));
    }

    public function clearReceiptAsn()
    {
        Artisan::call('clear:receiptasn');

        return redirect()->back()->with(session()->flash('success', 'Limpieza de recibos sin llegar realizados con éxito.'));
    }

    public function createuuidtouser()
    {
        Artisan::call('create:uuid-to-user');

        return redirect()->back()->with(session()->flash('success', 'Los usuarios ahora cuentan con un UUID.'));
    }
}
