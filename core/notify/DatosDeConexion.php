<?php

namespace Core\Notify;

final readonly class DatosDeConexion
{
    public function __construct(
        public ModoDeConexion $modo,
        #[\SensitiveParameter] public string $secreto,
        public string $remitente,
        public string $nombre,
        public ?string $usuario = null,
        public ?int $puerto = null,
    ) {}

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['modo' => $this->modo->value, 'remitente' => $this->remitente, 'secreto' => 'oculto'];
    }
}
