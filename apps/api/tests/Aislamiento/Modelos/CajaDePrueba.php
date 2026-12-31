<?php

namespace Tests\Aislamiento\Modelos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

final class CajaDePrueba extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'caja';

    protected $guarded = [];
}
