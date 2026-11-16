@include('errors.layout', [
    'code' => 403,
    'heading' => "You can't perform this operation",
    'text' => 'Your role does not allow this action. Ask your administrator if you think this is a mistake.',
])
