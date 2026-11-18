<div class="min-w-0 overflow-x-auto rounded-md border border-graphite-700">
    <table class="w-full text-left text-sm">
        <caption class="border-b border-graphite-700 bg-graphite-900 px-3 py-2 text-left font-medium">{{ $caption }}</caption>
        <thead class="text-xs text-graphite-400">
            <tr>
                @foreach ($columns as $column)
                    <th scope="col" class="px-3 py-2 font-medium">{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-graphite-800">
            @foreach ($rows as $row)
                <tr class="align-top">
                    @foreach ($row as $index => $cell)
                        @if ($index === 0)
                            <th scope="row" class="px-3 py-2 font-mono font-medium tabular-nums whitespace-nowrap">{{ $cell }}</th>
                        @else
                            <td @class(['px-3 py-2', 'font-mono text-xs text-graphite-100' => $index === 1 && count($columns) === 3, 'text-graphite-400' => ! ($index === 1 && count($columns) === 3)])>{{ $cell }}</td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
