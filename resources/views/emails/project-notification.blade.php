<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $subjectLine }}</title>
</head>
<body style="font-family: Arial, sans-serif; background: #f3f4f6; padding: 24px;">
    <div style="max-width: 560px; margin: 0 auto; background: #ffffff; border-radius: 8px; padding: 24px;">
        <h1 style="color: #3730a3; font-size: 20px;">{{ $heading }}</h1>
        <p style="color: #374151; line-height: 1.5;">{{ $body }}</p>
        @if ($actionUrl)
            <p>
                <a href="{{ $actionUrl }}" style="display: inline-block; background: #4f46e5; color: #ffffff; padding: 10px 16px; border-radius: 6px; text-decoration: none;">
                    {{ $actionLabel }}
                </a>
            </p>
        @endif
        <p style="color: #6b7280; font-size: 12px; margin-top: 24px;">
            {{ $footer }}
        </p>
    </div>
</body>
</html>
