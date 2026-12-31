<?php

namespace Core\Notify;

final class Plantilla
{
    public static function asunto(Mensaje $mensaje): string
    {
        return self::sinCampos(trim((string) preg_replace('/\s+/u', ' ', $mensaje->asunto)));
    }

    public static function texto(Mensaje $mensaje, string $firma): string
    {
        $partes = $mensaje->parrafos;
        if ($mensaje->boton !== null && $mensaje->direccion !== null) {
            $partes[] = "$mensaje->boton: $mensaje->direccion";
        }

        return self::sinCampos(implode("\n\n", [...$partes, $firma]));
    }

    public static function html(Mensaje $mensaje, string $firma): string
    {
        $parrafos = implode('', array_map(
            fn (string $parrafo): string => '<p style="margin:0 0 16px">'.nl2br(self::escapar($parrafo), false).'</p>',
            $mensaje->parrafos,
        ));
        $boton = $mensaje->boton === null || $mensaje->direccion === null ? '' : sprintf(
            '<p style="margin:24px 0"><a href="%s" style="display:inline-block;padding:12px 22px;border-radius:8px;background:#1e2936;color:#ffffff;text-decoration:none;font-weight:600">%s</a></p>',
            self::escapar($mensaje->direccion),
            self::escapar($mensaje->boton),
        );

        return '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
            .'<body style="margin:0;background:#f4f5f7;font-family:Arial,sans-serif;font-size:16px;line-height:1.5;color:#1e2936">'
            .'<div style="max-width:560px;margin:0 auto;padding:32px 24px;background:#ffffff">'
            .'<h1 style="margin:0 0 20px;font-size:22px;line-height:1.3">'.self::escapar($mensaje->asunto).'</h1>'
            .$parrafos.$boton
            .'<p style="margin:32px 0 0;font-size:14px;color:#5b6673">'.self::escapar($firma).'</p></div></body></html>';
    }

    private static function escapar(string $texto): string
    {
        return strtr(e($texto), ['{' => '&#123;', '}' => '&#125;']);
    }

    private static function sinCampos(string $texto): string
    {
        return strtr($texto, ['{' => '(', '}' => ')']);
    }
}
