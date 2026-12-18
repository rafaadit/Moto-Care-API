<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>MotoCare API</title><link rel="icon" type="image/png" href="{{ asset('brand/favicon.png').'?v='.filemtime(public_path('brand/favicon.png')) }}"><link rel="stylesheet" href="{{ asset('swagger-ui/swagger-ui.css') }}"></head>
<body><div id="swagger-ui"></div><script src="{{ asset('swagger-ui/swagger-ui-bundle.js') }}"></script><script>window.onload = () => SwaggerUIBundle({url:'{{ url('/api/openapi.json') }}',dom_id:'#swagger-ui',deepLinking:true,persistAuthorization:false});</script></body>
</html>
