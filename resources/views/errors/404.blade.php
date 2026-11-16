@include('errors.layout', [
    'code' => 404,
    'heading' => 'This page took a different route',
    'text' => 'We could not find the page you asked for. It may have been moved or the link is wrong.',
])
