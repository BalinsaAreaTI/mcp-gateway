<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        // Conserva los guards reales del permiso global instalado. No otorga acceso a usuarios.
        foreach (Permission::query()->where('name', 'Enviar documentos por correo')->pluck('guard_name')->unique() as $guard) {
            Permission::findOrCreate('Enviar certificados de calibracion por correo', $guard);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // No retirar asignaciones que el administrador haya realizado después de instalar.
    }
};
