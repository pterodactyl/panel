<?php

declare(strict_types=1);

namespace Pterodactyl\Actions\Eggs\Variables;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Pterodactyl\Contracts\Eggs\CreatesEggVariables;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Rules\UnreservedEnvironmentVariable;
use Pterodactyl\Rules\ValidRuleSet;

final class CreateEggVariable implements CreatesEggVariables
{
    /**
     * Pass the egg to hold the environment variable name unique among its variables, and the
     * variable being updated so its own name is not taken for a duplicate.
     *
     * @return NormalizedValidationRules
     */
    public static function rules(?Egg $egg = null, ?EggVariable $ignore = null): array
    {
        $environmentVariable = ['required', 'regex:/^[\w]{1,191}$/', new UnreservedEnvironmentVariable];
        if ($egg instanceof Egg) {
            $environmentVariable[] = Rule::unique(EggVariable::class, 'env_variable')->where('egg_id', $egg->id)->ignore($ignore);
        }

        return [
            'name' => ['required', 'string', 'min:1', 'max:191'],
            'description' => ['sometimes', 'nullable', 'string'],
            'env_variable' => $environmentVariable,
            'rules' => ['bail', 'required', 'string', new ValidRuleSet],
            'default_value' => ['present', 'nullable', 'string'],
            'options' => ['sometimes', 'array', 'list'],
            'options.*' => ['string'],
        ];
    }

    public function create(Egg $egg, array $input): EggVariable
    {
        $validated = Validator::validate($input, self::rules($egg));
        $options = Arr::array($validated, 'options', []);

        // A variable given no description or default value gets a blank one, and the options set
        // whether users can see and edit it; any other option is ignored.
        $variable = $egg->variables()->create([
            ...Arr::except($validated, 'options'),
            'description' => $validated['description'] ?? '',
            'default_value' => $validated['default_value'] ?? '',
            'user_viewable' => in_array('user_viewable', $options, true),
            'user_editable' => in_array('user_editable', $options, true),
        ]);

        return $variable->refresh();
    }
}
