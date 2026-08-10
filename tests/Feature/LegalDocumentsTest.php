<?php

namespace Tests\Feature;

use Tests\TestCase;

class LegalDocumentsTest extends TestCase
{
    public function test_legal_documents_are_public_and_cross_linked(): void
    {
        $this->get(route('legal.security'))
            ->assertOk()
            ->assertSee('Política de Seguridad de la Información')
            ->assertSee(route('legal.privacy'))
            ->assertSee(route('legal.terms'));

        $this->get(route('legal.privacy'))
            ->assertOk()
            ->assertSee('Política de Privacidad y Tratamiento de Datos')
            ->assertSee('No vendemos datos personales')
            ->assertSee('Ley 172-13', false);

        $this->get(route('legal.terms'))
            ->assertOk()
            ->assertSee('Términos, Condiciones y Descargos de Responsabilidad')
            ->assertSee('no sustituye inspecciones físicas')
            ->assertSee('no adquiere automáticamente autorización fiscal');
    }

    public function test_landing_links_to_all_legal_documents(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('legal.security'))
            ->assertSee(route('legal.privacy'))
            ->assertSee(route('legal.terms'));
    }
}
