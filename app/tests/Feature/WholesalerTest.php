<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreAccount;
use App\Models\User;
use App\Models\Wholesaler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WholesalerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_register_and_update_a_wholesaler(): void
    {
        $this->actingAs(User::factory()->create(), 'web');
        $this->get(route('admin.wholesalers.create'))->assertOk()->assertSee('Persona de contacto');
        $this->post(route('admin.wholesalers.store'), ['email' => 'incorrecto'])->assertSessionHasErrors(['name', 'email']);
        $data = ['name' => 'Distribuidora Sur', 'contact' => 'Ana', 'phone' => '+56 9 1234 5678', 'email' => 'ana@example.com', 'conditions' => 'Pedido mínimo de diez discos'];
        $this->post(route('admin.wholesalers.store'), $data)->assertRedirect(route('admin.wholesalers'));
        $this->assertDatabaseHas('wholesalers', $data);
        $supplier = Wholesaler::sole();
        $this->get(route('admin.wholesalers.edit', $supplier))->assertOk()->assertSee($data['email']);
        $this->put(route('admin.wholesalers.update', $supplier), ['name' => 'Distribuidora Norte'])->assertRedirect(route('admin.wholesalers'));
        $this->get(route('admin.wholesalers'))->assertOk()->assertSee('Distribuidora Norte')->assertSee('Editar mayorista');
        $this->assertDatabaseCount('wholesalers', 1);
    }

    public function test_verified_store_can_read_directory_while_agreement_is_hidden(): void
    {
        $this->get(route('portal.wholesalers'))->assertRedirect(route('portal.login'));
        $store = Store::create(['name' => 'Discos', 'url' => 'https://discos.example', 'platform' => 'woocommerce', 'currency' => 'MXN', 'active' => true, 'interval_hours' => 48, 'portal_limited' => true]);
        $account = new StoreAccount(['name' => 'Encargado', 'email' => 'ventas@discos.example', 'password' => 'ExamplePassword123']);
        $account->store_id = $store->id;
        $account->save();
        $this->actingAs($account, 'store')->get(route('portal.wholesalers'))->assertRedirect(route('portal.verification'));
        $account->forceFill(['email_verified_at' => now()])->save();
        Wholesaler::create(['name' => 'Distribuidora Sur', 'conditions' => 'Compra mínima de diez discos']);
        $this->get(route('portal.wholesalers'))->assertOk()->assertSee('Compra mínima de diez discos')->assertDontSee('Editar mayorista')->assertDontSee('Agregar mayorista')->assertDontSee('Plan y acuerdo');
        $this->post(route('admin.wholesalers.store'), ['name' => 'Otro'])->assertRedirect();
        $this->assertDatabaseCount('wholesalers', 1);
        $this->get(route('portal.plan'))->assertNotFound();
        $this->post(route('portal.plan.sign'))->assertNotFound();
    }
}
