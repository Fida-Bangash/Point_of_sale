{{-- Options of one list with both levels. Needs $categories (Category::choices()) and $selected ("5", "s7" or null). --}}
@foreach($categories as $c)
<option value="{{ $c->id }}" @selected((string) $selected === (string) $c->id)>{{ $c->name }}</option>
@foreach($c->subcategories as $sub)
<option value="s{{ $sub->id }}" @selected((string) $selected === 's' . $sub->id)>{{ $c->name }} / {{ $sub->name }}</option>
@endforeach
@endforeach
