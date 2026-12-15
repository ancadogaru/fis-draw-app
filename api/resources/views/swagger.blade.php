<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>FIS Draw API</title>
  {{-- Pinned with Subresource Integrity: the CDN cannot swap the code. Upgrading means new hashes. --}}
  <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5.36.0/swagger-ui.css"
        integrity="sha384-z/AtSaOHGn5MJ5auAHXUypohywlIWLBZo1jeGmhdpVIbCnFhxAH92cwdV41oyINc" crossorigin="anonymous">
</head>
<body>
<div id="swagger"></div>
<script src="https://unpkg.com/swagger-ui-dist@5.36.0/swagger-ui-bundle.js"
        integrity="sha384-fUpRgC19yPykTqzdrUbdAg8NTiu16NEKf9U12J+IJWCg8/1mEI8f2+PEIz60Wyd+" crossorigin="anonymous"></script>
{{-- Its SHA-256 is allowed by the Content-Security-Policy in routes/web.php: change one, change both. --}}
<script>SwaggerUIBundle({ url: '/openapi.yaml', dom_id: '#swagger' });</script>
</body>
</html>
