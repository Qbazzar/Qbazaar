<datalist id="icon-names">
    @foreach (\App\Rules\KnownIconName::names() as $iconName)
        <option value="{{ $iconName }}"></option>
    @endforeach
</datalist>
