<?php
// يحوّل زيارة مجلد المشروع في XAMPP إلى المجلد العام public.
header('Location: public/', true, 302);
exit;
