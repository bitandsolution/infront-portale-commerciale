<?php

namespace App\Domain\Users\Actions;

use App\Domain\Users\Data\NewUserData;
use App\Domain\Users\Data\UserImportReport;
use App\Domain\Users\Data\UserImportRow;
use App\Enums\Role;
use App\Models\User;
use App\Support\Text;
use Illuminate\Support\Facades\Validator;

/**
 * Creates the users of the CSV prepared from the old system (D-229, D-529; slice F9-01), one by
 * one with CreateUser: author the system, audit user.created, no password and **no e-mail**. The
 * activation links leave on the go-live day with users:send-activations (§5.6.4, point 7).
 *
 * A row is created when it has name, surname, a valid e-mail and a role among admin, gestore and
 * agente (also in English). An e-mail already in the portal is left as it is; a row with an error
 * or with an e-mail already met in the file is skipped and reported. Never reads a password.
 *
 * The command runs it in a transaction, rolled back with --dry-run.
 */
final class ImportUsers
{
    /** Role names accepted in the column "ruolo". */
    private const array ROLES = [
        'admin' => Role::Admin,
        'amministratore' => Role::Admin,
        'gestore' => Role::Manager,
        'manager' => Role::Manager,
        'agente' => Role::Agent,
        'agent' => Role::Agent,
    ];

    public function __construct(private readonly CreateUser $createUser) {}

    /**
     * @param  list<UserImportRow>  $rows
     */
    public function handle(array $rows): UserImportReport
    {
        $created = [];
        $existing = [];
        $anomalies = [];
        $seen = [];

        foreach ($rows as $row) {
            $problem = $this->problem($row, $seen);

            if ($problem !== null) {
                $anomalies[] = $problem;

                continue;
            }

            $seen[$row->email] = true;

            if (User::query()->where('email', $row->email)->exists()) {
                $existing[] = $row->email;

                continue;
            }

            $role = self::ROLES[$row->role];

            $user = $this->createUser->handle(
                new NewUserData($row->firstName, $row->lastName, $row->email, $role, phone: $row->phone),
                sendLink: false,
            );

            $created[] = Text::get('users.import.created_line', [
                'name' => $user->first_name.' '.$user->last_name,
                'email' => $user->email,
                'role' => $role->label(),
            ]);
        }

        return new UserImportReport($created, $existing, $anomalies);
    }

    /**
     * Reason why the row is skipped, or null when it can be imported.
     *
     * @param  array<string, true>  $seen
     */
    private function problem(UserImportRow $row, array $seen): ?string
    {
        $rules = CreateUser::rules(withPassword: false);
        $rules['email'] = array_values(array_filter($rules['email'], fn (mixed $rule): bool => $rule !== 'unique:users,email'));

        $validator = Validator::make([
            'first_name' => $row->firstName,
            'last_name' => $row->lastName,
            'email' => $row->email,
            'phone' => $row->phone === '' ? null : $row->phone,
        ], $rules);

        if ($validator->fails()) {
            return Text::get('users.import.row_invalid', [
                'line' => (string) $row->line,
                'errors' => implode(' ', $validator->errors()->all()),
            ]);
        }

        if (! array_key_exists($row->role, self::ROLES)) {
            return Text::get('users.import.role_invalid', ['line' => (string) $row->line, 'role' => $row->role]);
        }

        if (isset($seen[$row->email])) {
            return Text::get('users.import.duplicate', ['line' => (string) $row->line, 'email' => $row->email]);
        }

        return null;
    }
}
