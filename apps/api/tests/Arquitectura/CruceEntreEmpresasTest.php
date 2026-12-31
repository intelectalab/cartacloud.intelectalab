<?php

use Symfony\Component\Finder\Finder;

const QUIEN_PUEDE_CRUZAR = ['AbrirDireccion.php', 'CrearListaGeneral.php', 'CrearRolesDeFabrica.php', 'PuertaDeLaRed.php'];

function crucesEntreEmpresas(string $carpeta): array
{
    $usos = [];
    foreach (Finder::create()->files()->name('*.php')->in($carpeta)->sortByName() as $archivo) {
        if (preg_match('/Tenancy::ejecutarComo\b/', $archivo->getContents())) {
            $usos[] = $archivo->getFilename();
        }
    }

    return array_values(array_diff($usos, QUIEN_PUEDE_CRUZAR));
}

it('el restaurante solo cruza a otra empresa por la puerta de la red', function () {
    expect(crucesEntreEmpresas(dirname(base_path(), 2).'/pos'))->toBe([]);
});

it('nombra a quien cruza por su cuenta', function () {
    expect(crucesEntreEmpresas(base_path('tests/Violaciones/Cruces')))->toBe(['MiraOtraEmpresa.php']);
});
