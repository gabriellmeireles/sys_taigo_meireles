<?php

use Illuminate\Support\Facades\Schedule;

/*
| Tarefas agendadas (o worker roda "schedule:work"; em produção, cron a cada minuto).
*/

// P-20: mensagens de contato com mais de 24 meses são excluídas todo dia
Schedule::command('contact:prune')->dailyAt('03:15')->timezone(config('platform.timezone'))->withoutOverlapping();

// Métricas: consolida os dias encerrados e apaga os eventos brutos com mais de 90 dias
Schedule::command('analytics:aggregate')->dailyAt('00:10')->timezone(config('platform.timezone'))->withoutOverlapping();

// P-19: base de país por IP (DB-IP Lite) atualizada todo mês, só quando ligada no .env
Schedule::command('geoip:update')->monthlyOn(3, '04:30')->timezone(config('platform.timezone'))
    ->when(fn () => config('platform.geoip.driver') === 'mmdb')->withoutOverlapping();
