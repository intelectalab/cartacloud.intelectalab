<?php

namespace Core\Notify;

final readonly class Mensaje
{
    /** @param  non-empty-list<string>  $parrafos */
    public function __construct(
        public string $destino,
        public string $asunto,
        public array $parrafos,
        public ?string $boton = null,
        #[\SensitiveParameter] public ?string $direccion = null,
    ) {}

    /** @return array<string, mixed> */
    public function comoDatos(): array
    {
        return get_object_vars($this);
    }

    /** @param  array{destino: string, asunto: string, parrafos: non-empty-list<string>, boton: string|null, direccion: string|null}  $datos */
    public static function desde(array $datos): self
    {
        return new self(...$datos);
    }
}
