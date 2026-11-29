<?php

use App\Http\Controllers\Public\ShellController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Site público: HTML inicial com meta (P-16), sitemap e robots
|--------------------------------------------------------------------------
| Sem o grupo "web": nada de sessão nem cookies para o visitante (P-26).
| Em produção, o servidor web do site encaminha para /_shell/{caminho} o que não
| for arquivo estático. sitemap.xml e robots.txt ficam na raiz do site.
*/

Route::get('sitemap.xml', [ShellController::class, 'sitemap']);
Route::get('robots.txt', [ShellController::class, 'robots']);
Route::get('_shell/{path?}', [ShellController::class, 'page'])->where('path', '.*');
