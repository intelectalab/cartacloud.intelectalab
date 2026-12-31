<?php

namespace Core\Notify;

enum ModoDeConexion: string
{
    case Api = 'api';
    case Smtp = 'smtp';
}
