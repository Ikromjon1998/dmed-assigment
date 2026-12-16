<?php

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

arch()->preset()->php();

arch()->preset()->security();

arch('env() is read only in config files')
    ->expect('env')
    ->not->toBeUsedIn('App');

arch('actions are final classes with one entry point')
    ->expect('App\Actions')
    ->toBeFinal()
    ->toHaveMethod('handle');

arch('contracts are interfaces')
    ->expect('App\Contracts')
    ->toBeInterfaces();

arch('controllers do not reach into storage or the query builder directly')
    ->expect('App\Http\Controllers')
    ->toHaveSuffix('Controller')
    ->not->toUse([Storage::class, DB::class]);

arch('jobs are queued and hand the work to an action')
    ->expect('App\Jobs')
    ->toImplement(ShouldQueue::class)
    ->not->toUse([Storage::class, DB::class]);

arch('form requests')
    ->expect('App\Http\Requests')
    ->toExtend(FormRequest::class)
    ->toHaveSuffix('Request');

arch('resources')
    ->expect('App\Http\Resources')
    ->toExtend(JsonResource::class)
    ->toHaveSuffix('Resource');

arch('models hold data and never touch the disk')
    ->expect('App\Models')
    ->toExtend(Model::class)
    ->not->toUse(Storage::class);
