<?php

namespace App\Services\JobRoles;

/**
 * Prompt de asignación de rol por título (borrador v1 en database/data/ai_prompts/roles_v1.txt). El catálogo vigente
 * (roles activos) se inserta en {{catalogo}} con un número por rol. En la fase siguiente pasará a ai_prompts como
 * tipo "rol", con versiones, como los prompts de la clasificación TI.
 */
class RolePrompt
{
    public const FILE = 'database/data/ai_prompts/roles_v1.txt';

    /** @return array{system: string, numbers: array<int, int>} numbers: número en el prompt => job_roles.id */
    public static function build(): array
    {
        $lines = [];
        $numbers = [];
        foreach (RoleCatalog::rows(true) as $i => $r) {
            $n = $i + 1;
            $numbers[$n] = $r['id'];
            $lines[] = "{$n} | {$r['name']} | {$r['description']} | {$r['examples']}";
        }
        $template = (string) file_get_contents(base_path(self::FILE));

        return ['system' => str_replace('{{catalogo}}', implode("\n", $lines), $template), 'numbers' => $numbers];
    }
}
