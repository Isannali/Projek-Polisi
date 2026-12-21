{{-- Saran pangkat Polri; isian tetap bebas (PNS atau penulisan lain boleh). --}}
<datalist id="pangkat-pilihan">@foreach (['Bripda', 'Briptu', 'Brigpol', 'Bripka', 'Aipda', 'Aiptu', 'Ipda', 'Iptu', 'AKP', 'Kompol', 'AKBP', 'Kombes Pol', 'Brigjen Pol', 'Irjen Pol', 'Komjen Pol', 'Jenderal Pol', 'PNS'] as $p)<option value="{{ $p }}">@endforeach</datalist>
