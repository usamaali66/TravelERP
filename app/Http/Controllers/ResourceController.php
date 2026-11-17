<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * List → Add → Edit → Delete (with a confirmation page) for simple modules.
 *
 * A subclass names its model, route prefix and Form Request, and describes its list columns
 * and form fields. The permission gate (route name → feature switch) protects every action;
 * this class only holds the shared mechanics: search, sort, pagination, CSV export,
 * transactions, pop-up messages and the "blocked while in use" delete rule.
 *
 * To add a simple module: extend this class, add a Form Request, add the route group and
 * map the route prefix in config/permissions.php (see docs/ADJUSTING.md).
 *
 * @template TModel of Model
 */
abstract class ResourceController extends Controller
{
    /** @var class-string<TModel> */
    protected string $model;

    /** Route name prefix, e.g. "people.departments". */
    protected string $routeBase;

    /** Permission feature key (for the @perm checks in the shared views). */
    protected string $feature;

    protected string $singular;

    protected string $plural;

    /** @var class-string<FormRequest> */
    protected string $request;

    /** Attribute that names a record in messages and confirmations. */
    protected string $titleAttribute = 'name';

    /** @var list<string> columns the search box looks in */
    protected array $search = ['name'];

    /** @var list<string> */
    protected array $sortable = ['name', 'created_at'];

    protected string $defaultSort = 'name';

    protected string $defaultDirection = 'asc';

    protected bool $exportable = false;

    /** Short help text under the page title of the form. */
    protected string $formHelp = '';

    /**
     * List columns: [['key' => 'name', 'label' => 'Name', 'sort' => true, 'type' => 'text|active|money|date|datetime|badge', 'value' => fn (Model) => string]].
     *
     * @return list<array<string, mixed>>
     */
    abstract protected function columns(): array;

    /**
     * Form fields: [['name' => 'name', 'label' => 'Name', 'type' => 'text|email|number|money|select|textarea|checkbox|date', 'required' => true, 'options' => [], 'hint' => '', 'full' => false]].
     *
     * @param  TModel|null  $record
     * @return list<array<string, mixed>>
     */
    abstract protected function fields(?Model $record): array;

    /**
     * Extra list filters: [['name' => 'group', 'label' => 'Group', 'options' => [...], 'column' => 'group']].
     *
     * @return list<array<string, mixed>>
     */
    protected function filters(): array
    {
        return [];
    }

    /**
     * Why the record cannot be deleted (shown on the confirmation page), or null when it can.
     *
     * @param  TModel  $record
     */
    protected function deleteBlocker(Model $record): ?string
    {
        return null;
    }

    /**
     * @return Builder<TModel>
     */
    protected function query(Request $request): Builder
    {
        return $this->model::query();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  TModel|null  $record
     * @return array<string, mixed>
     */
    protected function prepare(array $data, ?Model $record): array
    {
        return $data;
    }

    /**
     * @param  TModel  $record
     */
    protected function saved(Model $record, bool $created): void
    {
        //
    }

    public function index(Request $request): View
    {
        return view('crud.index', [
            ...$this->shared(),
            'rows' => $this->listing($request)->paginate($this->perPage($request)),
            'columns' => $this->columns(),
            'filters' => $this->filters(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $columns = $this->columns();
        $rows = $this->listing($request)->limit(5000)->get();

        return response()->streamDownload(function () use ($columns, $rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_column($columns, 'label'));
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn (array $column): string => $this->plainCell($row, $column), $columns));
            }
            fclose($out);
        }, str($this->plural)->slug().'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function create(): View
    {
        return view('crud.form', [...$this->shared(), 'record' => null, 'fields' => $this->fields(null)]);
    }

    public function store(): RedirectResponse
    {
        $data = $this->prepare($this->validated(), null);

        $record = DB::transaction(function () use ($data): Model {
            $record = $this->model::query()->create($data);
            $this->saved($record, true);

            return $record;
        });

        return $this->done($this->routeBase.'.index', $this->singular.' added');
    }

    public function edit(int $id): View
    {
        $record = $this->find($id);

        return view('crud.form', [...$this->shared(), 'record' => $record, 'fields' => $this->fields($record)]);
    }

    public function update(int $id): RedirectResponse
    {
        $record = $this->find($id);
        request()->route()?->setParameter('record', $record);
        $data = $this->prepare($this->validated(), $record);

        DB::transaction(function () use ($record, $data): void {
            $record->update($data);
            $this->saved($record, false);
        });

        return $this->done($this->routeBase.'.index', $this->singular.' updated');
    }

    /**
     * The confirmation page every delete goes through.
     */
    public function delete(int $id): View
    {
        $record = $this->find($id);

        return view('crud.delete', [
            ...$this->shared(),
            'record' => $record,
            'blocked' => $this->deleteBlocker($record),
            'summary' => $this->summary($record),
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $record = $this->find($id);

        if ($reason = $this->deleteBlocker($record)) {
            return redirect()->route($this->routeBase.'.delete', $id)->with('toast', ['type' => 'error', 'message' => $reason]);
        }

        DB::transaction(fn () => $record->delete());

        return $this->done($this->routeBase.'.index', $this->singular.' deleted');
    }

    /**
     * @return TModel
     */
    protected function find(int $id): Model
    {
        return $this->query(request())->findOrFail($id);
    }

    /**
     * Resolving the Form Request from the container runs its authorization and validation.
     *
     * @return array<string, mixed>
     */
    protected function validated(): array
    {
        return app($this->request)->validated();
    }

    /**
     * @return Builder<TModel>
     */
    protected function listing(Request $request): Builder
    {
        $query = $this->query($request);
        $term = trim((string) $request->query('q', ''));

        if ($term !== '' && $this->search !== []) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $query->where(function (Builder $inner) use ($like): void {
                foreach ($this->search as $column) {
                    $inner->orWhere($column, 'like', $like);
                }
            });
        }

        foreach ($this->filters() as $filter) {
            $value = $request->query($filter['name']);
            if ($value !== null && $value !== '' && array_key_exists((string) $value, $filter['options'])) {
                $query->where($filter['column'] ?? $filter['name'], $value);
            }
        }

        [$sort, $direction] = $this->sorting($request, $this->sortable, $this->defaultSort, $this->defaultDirection);

        return $query->orderBy($sort, $direction)->orderBy($query->getModel()->getQualifiedKeyName());
    }

    /**
     * Label → value pairs shown on the delete confirmation page.
     *
     * @param  TModel  $record
     * @return array<string, string>
     */
    protected function summary(Model $record): array
    {
        $summary = [];
        foreach (array_slice($this->columns(), 0, 4) as $column) {
            $summary[$column['label']] = $this->plainCell($record, $column);
        }

        return $summary;
    }

    /**
     * @param  TModel  $record
     * @param  array<string, mixed>  $column
     */
    protected function plainCell(Model $record, array $column): string
    {
        if (isset($column['value'])) {
            return trim(strip_tags((string) $column['value']($record)));
        }

        $value = data_get($record, $column['key']);

        return match ($column['type'] ?? 'text') {
            'active' => $value ? 'Active' : 'Inactive',
            'date' => fmt_date($value, ''),
            'datetime' => fmt_datetime($value, ''),
            default => $value instanceof \BackedEnum ? (string) $value->value : (string) $value,
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function shared(): array
    {
        return [
            'routeBase' => $this->routeBase,
            'feature' => $this->feature,
            'singular' => $this->singular,
            'plural' => $this->plural,
            'titleAttribute' => $this->titleAttribute,
            'exportable' => $this->exportable,
            'formHelp' => $this->formHelp,
            'searchable' => $this->search !== [],
        ];
    }
}
