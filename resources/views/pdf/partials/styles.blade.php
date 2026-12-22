{{-- Base styles shared by every PDF: page, typography and the document header. --}}
html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
* { box-sizing: border-box; }
body {
    font-family: "DejaVu Sans", "Helvetica Neue", Arial, sans-serif;
    font-size: 10px;
    line-height: 1.5;
    color: #1f2937;
    margin: 0;
}

.doc-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding-bottom: 12px;
    margin-bottom: 18px;
    border-bottom: 2px solid #db2777;
}
.doc-header img { width: 36px; height: 36px; }
.doc-header .titles { flex: 1; }
.doc-header h1 { font-size: 18px; line-height: 1.2; margin: 0; color: #111827; }
.doc-header .subtitle { color: #6b7280; font-size: 10px; }
.doc-header .count { text-align: right; color: #6b7280; font-size: 9px; }
.doc-header .count strong { display: block; font-size: 16px; color: #111827; }

.badge {
    display: inline-block;
    font-size: 8.5px;
    font-weight: bold;
    border-radius: 999px;
    padding: 2px 8px;
    border: 1px solid;
}
.badge .badge-label { font-weight: normal; opacity: .75; }
.tone-gray   { color: #374151; background: #f3f4f6; border-color: #e5e7eb; }
.tone-blue   { color: #1d4ed8; background: #eff6ff; border-color: #bfdbfe; }
.tone-green  { color: #047857; background: #ecfdf5; border-color: #a7f3d0; }
.tone-amber  { color: #b45309; background: #fffbeb; border-color: #fde68a; }
.tone-red    { color: #b91c1c; background: #fef2f2; border-color: #fecaca; }
