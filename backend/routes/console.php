<?php

use Illuminate\Support\Facades\Schedule;

/*
| Tarefas agendadas (o worker roda "schedule:work"; em produção, cron a cada minuto).
*/

// P-20: mensagens de contato com mais de 24 meses são excluídas todo dia
Schedule::command('contact:prune')->dailyAt('03:15')->timezone(config('platform.timezone'))->withoutOverlapping();
