<?php
if (!function_exists('sp_page_enabled')) {
    require_once __DIR__ . '/../config/school_policy.php';
}
$tp_page = $_GET['page'] ?? 'dashboard';
function tp_sb_ok(string $key): bool { return sp_page_enabled($key); }
function tp_sb_any(array $keys): bool {
    foreach ($keys as $k) { if (tp_sb_ok($k)) return true; }
    return false;
}
// লোগো আইকন base64 data URI হিসেবে সরাসরি এমবেড করা — আলাদা ফাইল পাথের উপর
// নির্ভরতা নেই, তাই কখনো broken image দেখাবে না
$tp_brand_icon_data_uri = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxNjAgMTYwIiB3aWR0aD0iMTYwIiBoZWlnaHQ9IjE2MCI+DQogIDxyZWN0IHg9IjYiIHk9IjYiIHdpZHRoPSIxNDgiIGhlaWdodD0iMTQ4IiByeD0iMzQiIGZpbGw9IiNGRkZGRkYiIHN0cm9rZT0iIzE2Mjg1QiIgc3Ryb2tlLXdpZHRoPSI2Ii8+DQogIDxyZWN0IHg9IjEzIiB5PSIxMyIgd2lkdGg9IjEzNCIgaGVpZ2h0PSIxMzQiIHJ4PSIyNyIgZmlsbD0ibm9uZSIgc3Ryb2tlPSIjMURCNUFDIiBzdHJva2Utd2lkdGg9IjIuNSIgc3Ryb2tlLW9wYWNpdHk9IjAuODUiLz4NCiAgPGcgdHJhbnNmb3JtPSJ0cmFuc2xhdGUoLTE4LCAtMTMuOTIpIHNjYWxlKDAuOTgpIiBmaWxsPSIjMEIxMzIwIj4NCiAgICA8cGF0aCBkPSJNIDk4LjggNjMuMSBRIDEwMC4wIDYyLjggMTAxLjIgNjMuMSBMIDE1Ni4yIDc3LjEgUSAxNTcuNiA3Ny41IDE1Ni4yIDc4LjAgTCAxNDMuMyA4MS4zIEwgMTQzLjMgMTAxLjggTCAxNDQuMyAxMDIuMyBMIDE0NC4zIDEwNy40IEwgMTQwLjMgMTA3LjQgTCAxNDAuMyAxMDIuMyBMIDE0MS4zIDEwMS44IEwgMTQxLjMgODEuOCBMIDEzMC4wIDg0LjcgTCAxMzAuMCA5Ni41IFEgMTAwLjAgODcuOSA3MC4wIDk2LjUgTCA3MC4wIDg3LjQgUSA5MC4wIDgyLjIgMTE0LjggODEuOSBRIDg5LjAgODAuMiA2OS44IDg0LjYgTCA0My44IDc4LjAgUSA0Mi40IDc3LjUgNDMuOCA3Ny4xIFoiLz4NCiAgICA8cGF0aCBkPSJNNjkuOTIgMTAwLjAxIFE3MC4xMiAxMDAuMDAgNzAuMzIgOTkuOTkgUTcwLjUyIDk5Ljk4IDcwLjcyIDk5Ljk4IFE3MC45MiA5OS45NyA3MS4xMiA5OS45OCBRNzEuMzIgOTkuOTggNzEuNTIgOTkuOTkgUTcxLjczIDEwMC4wMCA3MS45MyAxMDAuMDIgUTcyLjEyIDEwMC4wNCA3Mi4zMiAxMDAuMDcgUTcyLjUyIDEwMC4wOSA3Mi43MiAxMDAuMTEgUTcyLjkyIDEwMC4xNCA3My4xMiAxMDAuMTcgUTczLjMyIDEwMC4yMCA3My41MiAxMDAuMjYgUTczLjcyIDEwMC4zMiA3My45MiAxMDAuNDEgUTc0LjEyIDEwMC41MCA3NC4zMyAxMDAuNjAgUTc0LjUzIDEwMC43MCA3NC43MiAxMDAuNzcgUTc0LjkyIDEwMC44NSA3NS4xMiAxMDAuOTIgUTc1LjMyIDEwMC45OSA3NS41MiAxMDEuMDggUTc1LjcyIDEwMS4xNiA3NS45MiAxMDEuMjggUTc2LjEyIDEwMS40MCA3Ni4zMiAxMDEuNTUgUTc2LjUyIDEwMS42OSA3Ni43MiAxMDEuODIgUTc2LjkyIDEwMS45NSA3Ny4xMyAxMDIuMDggUTc3LjMzIDEwMi4yMSA3Ny41MyAxMDIuMzYgUTc3LjcyIDEwMi41MSA3Ny45MiAxMDIuNjkgUTc4LjEyIDEwMi44OCA3OC4yNyAxMDMuMDggUTc4LjQzIDEwMy4yOCA3OC40OCAxMDMuNDcgUTc4LjUzIDEwMy42NyA3OC40NyAxMDMuODcgUTc4LjQxIDEwNC4wNyA3OC4yOSAxMDQuMjcgUTc4LjE2IDEwNC40NyA3Ny45OSAxMDQuNjQgUTc3LjgyIDEwNC44MiA3Ny42MiAxMDQuOTggUTc3LjQzIDEwNS4xNSA3Ny4yNSAxMDUuMzQgUTc3LjA3IDEwNS41MiA3Ni44OSAxMDUuNjkgUTc2LjcxIDEwNS44NiA3Ni41MiAxMDUuOTggUTc2LjMyIDEwNi4xMCA3Ni4xMiAxMDYuMTggUTc1LjkzIDEwNi4yNSA3NS43MyAxMDYuMjcgUTc1LjUzIDEwNi4yOSA3NS4zMyAxMDYuMjMgUTc1LjEyIDEwNi4xOCA3NC45MiAxMDYuMDUgUTc0LjcyIDEwNS45MyA3NC41MiAxMDUuNzggUTc0LjMzIDEwNS42MiA3NC4xMiAxMDUuNDcgUTczLjkyIDEwNS4zMSA3My43MiAxMDUuMjAgUTczLjUyIDEwNS4wOSA3My4zMiAxMDUuMDAgUTczLjEyIDEwNC45MiA3Mi45MyAxMDQuODQgUTcyLjczIDEwNC43NiA3Mi41MyAxMDQuNjkgUTcyLjMyIDEwNC42MSA3Mi4xMiAxMDQuNTQgUTcxLjkyIDEwNC40OCA3MS43MiAxMDQuNDQgUTcxLjUyIDEwNC4zOSA3MS4zMiAxMDQuMzcgUTcxLjEyIDEwNC4zNCA3MC45MiAxMDQuMzMgUTcwLjcyIDEwNC4zMyA3MC41MyAxMDQuMzMgUTcwLjMzIDEwNC4zNCA3MC4xMyAxMDQuMzggUTY5LjkzIDEwNC40MSA2OS43MiAxMDQuNDggUTY5LjUyIDEwNC41NSA2OS4zMiAxMDQuNjQgUTY5LjEyIDEwNC43MyA2OC45MiAxMDQuODIgUTY4LjcyIDEwNC45MSA2OC41MyAxMDUuMDMgUTY4LjMzIDEwNS4xNCA2OC4xNiAxMDUuMzEgUTY3Ljk4IDEwNS40OCA2Ny44NCAxMDUuNjggUTY3LjcwIDEwNS44OCA2Ny41NyAxMDYuMDcgUTY3LjQ0IDEwNi4yNyA2Ny4zNiAxMDYuNDcgUTY3LjI3IDEwNi42NyA2Ny4yMyAxMDYuODcgUTY3LjIwIDEwNy4wNyA2Ny4xOSAxMDcuMjcgUTY3LjE4IDEwNy40NyA2Ny4xOCAxMDcuNjcgUTY3LjE5IDEwNy44NyA2Ny4yMiAxMDguMDcgUTY3LjI2IDEwOC4yOCA2Ny4zNCAxMDguNDggUTY3LjQzIDEwOC42OCA2Ny41NyAxMDguODggUTY3LjcxIDEwOS4wNyA2Ny44NyAxMDkuMjcgUTY4LjAzIDEwOS40NyA2OC4yMSAxMDkuNjYgUTY4LjM4IDEwOS44NCA2OC41OCAxMDkuOTkgUTY4Ljc4IDExMC4xMyA2OC45OCAxMTAuMjYgUTY5LjE3IDExMC4zOSA2OS4zNyAxMTAuNTIgUTY5LjU3IDExMC42NSA2OS43NyAxMTAuNzcgUTY5Ljk4IDExMC44OCA3MC4xNyAxMTAuOTggUTcwLjM3IDExMS4wNyA3MC41NyAxMTEuMTcgUTcwLjc3IDExMS4yNyA3MC45NyAxMTEuMzggUTcxLjE3IDExMS40OSA3MS4zOCAxMTEuNTkgUTcxLjU4IDExMS43MCA3MS43NyAxMTEuNzcgUTcxLjk3IDExMS44NSA3Mi4xNyAxMTEuOTIgUTcyLjM4IDExMS45OCA3Mi41NyAxMTIuMDUgUTcyLjc3IDExMi4xMiA3Mi45NyAxMTIuMjIgUTczLjE4IDExMi4zMyA3My4zOCAxMTIuNDUgUTczLjU3IDExMi41OCA3My43NyAxMTIuNjcgUTczLjk3IDExMi43NiA3NC4xNyAxMTIuODIgUTc0LjM3IDExMi44OCA3NC41NyAxMTIuOTMgUTc0Ljc3IDExMi45OCA3NC45NyAxMTMuMDUgUTc1LjE3IDExMy4xMSA3NS4zOCAxMTMuMjIgUTc1LjU4IDExMy4zMiA3NS43OCAxMTMuNDcgUTc1Ljk4IDExMy42MSA3Ni4xNyAxMTMuNzQgUTc2LjM3IDExMy44NyA3Ni41NyAxMTMuOTggUTc2Ljc3IDExNC4wOSA3Ni45NyAxMTQuMjMgUTc3LjE4IDExNC4zNyA3Ny4zOCAxMTQuNTQgUTc3LjU4IDExNC43MiA3Ny43NyAxMTQuODkgUTc3Ljk3IDExNS4wNyA3OC4xNyAxMTUuMjUgUTc4LjM2IDExNS40MyA3OC41NCAxMTUuNjMgUTc4LjcxIDExNS44MyA3OC44NCAxMTYuMDMgUTc4Ljk4IDExNi4yMyA3OS4xMCAxMTYuNDIgUTc5LjIyIDExNi42MiA3OS4zNSAxMTYuODIgUTc5LjQ3IDExNy4wMyA3OS42MCAxMTcuMjIgUTc5LjcyIDExNy40MiA3OS44MSAxMTcuNjIgUTc5Ljg5IDExNy44MiA3OS45NSAxMTguMDMgUTgwLjAwIDExOC4yMyA4MC4wMyAxMTguNDIgUTgwLjA2IDExOC42MiA4MC4wNyAxMTguODIgUTgwLjA4IDExOS4wMiA4MC4xMCAxMTkuMjIgUTgwLjExIDExOS40MiA4MC4xNCAxMTkuNjIgUTgwLjE3IDExOS44MiA4MC4yMCAxMjAuMDIgUTgwLjIzIDEyMC4yMiA4MC4yNSAxMjAuNDIgUTgwLjI3IDEyMC42MiA4MC4yNyAxMjAuODIgUTgwLjI3IDEyMS4wMyA4MC4yNiAxMjEuMjIgUTgwLjI1IDEyMS40MiA4MC4yMyAxMjEuNjIgUTgwLjIxIDEyMS44MyA4MC4xOCAxMjIuMDIgUTgwLjE2IDEyMi4yMiA4MC4xMyAxMjIuNDIgUTgwLjExIDEyMi42MiA4MC4wOCAxMjIuODMgUTgwLjA0IDEyMy4wMyA4MC4wMCAxMjMuMjMgUTc5Ljk2IDEyMy40MyA3OS44OCAxMjMuNjIgUTc5LjgxIDEyMy44MiA3OS43MCAxMjQuMDIgUTc5LjU5IDEyNC4yMiA3OS40NiAxMjQuNDIgUTc5LjMzIDEyNC42MiA3OS4yMSAxMjQuODIgUTc5LjA5IDEyNS4wMiA3OC45NiAxMjUuMjIgUTc4Ljg0IDEyNS40MiA3OC42OCAxMjUuNjIgUTc4LjUyIDEyNS44MSA3OC4zMyAxMjYuMDAgUTc4LjE0IDEyNi4xOSA3Ny45NiAxMjYuMzcgUTc3Ljc3IDEyNi41NiA3Ny41NyAxMjYuNzIgUTc3LjM3IDEyNi44OCA3Ny4xNyAxMjcuMDEgUTc2Ljk4IDEyNy4xNCA3Ni43OCAxMjcuMjggUTc2LjU4IDEyNy40MSA3Ni4zOCAxMjcuNTQgUTc2LjE4IDEyNy42NyA3NS45OCAxMjcuNzcgUTc1Ljc4IDEyNy44NyA3NS41OCAxMjcuOTUgUTc1LjM4IDEyOC4wMiA3NS4xNyAxMjguMDggUTc0Ljk3IDEyOC4xNCA3NC43NyAxMjguMjEgUTc0LjU3IDEyOC4yOCA3NC4zNyAxMjguMzQgUTc0LjE3IDEyOC40MSA3My45NyAxMjguNDcgUTczLjc4IDEyOC41MyA3My41OCAxMjguNTggUTczLjM4IDEyOC42MyA3My4xOCAxMjguNjYgUTcyLjk4IDEyOC43MCA3Mi43OCAxMjguNzMgUTcyLjU3IDEyOC43NiA3Mi4zNyAxMjguNzkgUTcyLjE3IDEyOC44MiA3MS45NyAxMjguODQgUTcxLjc3IDEyOC44NiA3MS41NyAxMjguODcgUTcxLjM4IDEyOC44NyA3MS4xOCAxMjguODcgUTcwLjk4IDEyOC44NyA3MC43OCAxMjguODYgUTcwLjU4IDEyOC44NSA3MC4zOCAxMjguODQgUTcwLjE3IDEyOC44MyA2OS45NyAxMjguODEgUTY5Ljc4IDEyOC44MCA2OS41NyAxMjguNzggUTY5LjM3IDEyOC43NiA2OS4xNyAxMjguNzQgUTY4Ljk3IDEyOC43MSA2OC43NyAxMjguNjYgUTY4LjU3IDEyOC42MCA2OC4zOCAxMjguNTIgUTY4LjE4IDEyOC40NCA2Ny45NyAxMjguMzYgUTY3Ljc3IDEyOC4yOCA2Ny41NyAxMjguMjEgUTY3LjM4IDEyOC4xNCA2Ny4xNyAxMjguMDggUTY2Ljk3IDEyOC4wMyA2Ni43OCAxMjcuOTYgUTY2LjU4IDEyNy44OSA2Ni4zOCAxMjcuNzkgUTY2LjE3IDEyNy42OSA2NS45NyAxMjcuNTcgUTY1Ljc3IDEyNy40NSA2NS41NyAxMjcuMzMgUTY1LjM4IDEyNy4yMiA2NS4xNyAxMjcuMTIgUTY0Ljk3IDEyNy4wMiA2NC43OCAxMjYuOTEgUTY0LjU4IDEyNi43OSA2NC4zOSAxMjYuNjMgUTY0LjE5IDEyNi40NyA2NC4wMSAxMjYuMjkgUTYzLjgyIDEyNi4xMSA2My42MiAxMjUuOTUgUTYzLjQzIDEyNS43OSA2My4yNCAxMjUuNjMgUTYzLjA1IDEyNS40NiA2Mi44OCAxMjUuMjcgUTYyLjcwIDEyNS4wNyA2Mi41NCAxMjQuODcgUTYyLjM4IDEyNC42OCA2Mi4yMyAxMjQuNDcgUTYyLjA4IDEyNC4yNyA2MS45NSAxMjQuMDcgUTYxLjgyIDEyMy44OCA2MS43MyAxMjMuNjcgUTYxLjY0IDEyMy40NyA2MS42MyAxMjMuMjcgUTYxLjYyIDEyMy4wNyA2MS42OSAxMjIuODggUTYxLjc1IDEyMi42OCA2MS45MCAxMjIuNTEgUTYyLjA0IDEyMi4zMyA2Mi4yMyAxMjIuMjAgUTYyLjQzIDEyMi4wNyA2Mi42MyAxMjEuOTQgUTYyLjgyIDEyMS44MiA2My4wMiAxMjEuNjYgUTYzLjIzIDEyMS41MSA2My40MiAxMjEuMzYgUTYzLjYyIDEyMS4yMSA2My44MiAxMjEuMDkgUTY0LjAyIDEyMC45OCA2NC4yMiAxMjAuOTEgUTY0LjQyIDEyMC44NCA2NC42MiAxMjAuODIgUTY0LjgzIDEyMC44MSA2NS4wMiAxMjAuODQgUTY1LjIyIDEyMC44OCA2NS40MiAxMjAuOTggUTY1LjYxIDEyMS4wOSA2NS43NyAxMjEuMjYgUTY1LjkzIDEyMS40MyA2Ni4wOCAxMjEuNjMgUTY2LjIyIDEyMS44MyA2Ni4zNyAxMjIuMDIgUTY2LjUyIDEyMi4yMiA2Ni42OSAxMjIuNDIgUTY2Ljg2IDEyMi42MSA2Ny4wNCAxMjIuNzggUTY3LjIzIDEyMi45NSA2Ny40MyAxMjMuMDggUTY3LjYyIDEyMy4yMSA2Ny44MiAxMjMuMzQgUTY4LjAyIDEyMy40NyA2OC4yMiAxMjMuNTggUTY4LjQyIDEyMy43MCA2OC42MiAxMjMuNzkgUTY4LjgyIDEyMy44NyA2OS4wMiAxMjMuOTMgUTY5LjIyIDEyNC4wMCA2OS40MiAxMjQuMDQgUTY5LjYyIDEyNC4wOCA2OS44MiAxMjQuMTEgUTcwLjAyIDEyNC4xMyA3MC4yMiAxMjQuMTUgUTcwLjQyIDEyNC4xNiA3MC42MiAxMjQuMTcgUTcwLjgyIDEyNC4xOCA3MS4wMiAxMjQuMTggUTcxLjIyIDEyNC4xOSA3MS40MiAxMjQuMTkgUTcxLjYyIDEyNC4xOSA3MS44MyAxMjQuMTggUTcyLjAzIDEyNC4xNyA3Mi4yMiAxMjQuMTUgUTcyLjQyIDEyNC4xMiA3Mi42MiAxMjQuMDggUTcyLjgyIDEyNC4wNCA3My4wMiAxMjMuOTggUTczLjIyIDEyMy45MyA3My40MiAxMjMuODYgUTczLjYyIDEyMy43OCA3My44MiAxMjMuNjYgUTc0LjAyIDEyMy41MyA3NC4yMiAxMjMuMzUgUTc0LjQyIDEyMy4xNyA3NC42MCAxMjIuOTcgUTc0Ljc4IDEyMi43NyA3NC45MiAxMjIuNTcgUTc1LjA2IDEyMi4zNyA3NS4xNyAxMjIuMTcgUTc1LjI5IDEyMS45NyA3NS4zOCAxMjEuNzcgUTc1LjQ4IDEyMS41NyA3NS41MyAxMjEuMzcgUTc1LjU5IDEyMS4xNyA3NS42MSAxMjAuOTcgUTc1LjYyIDEyMC43OCA3NS42MSAxMjAuNTggUTc1LjYwIDEyMC4zOCA3NS41NSAxMjAuMTggUTc1LjUxIDExOS45OCA3NS40MyAxMTkuNzggUTc1LjM1IDExOS41OCA3NS4yNCAxMTkuMzggUTc1LjE0IDExOS4xOCA3NS4wMSAxMTguOTggUTc0Ljg4IDExOC43OCA3NC43MiAxMTguNTkgUTc0LjU2IDExOC40MSA3NC4zNyAxMTguMjcgUTc0LjE3IDExOC4xMiA3My45NyAxMTcuOTkgUTczLjc4IDExNy44NiA3My41OCAxMTcuNzEgUTczLjM4IDExNy41NiA3My4xOCAxMTcuNDEgUTcyLjk4IDExNy4yNiA3Mi43OCAxMTcuMTYgUTcyLjU3IDExNy4wNSA3Mi4zNyAxMTYuOTggUTcyLjE3IDExNi45MSA3MS45NyAxMTYuODQgUTcxLjc3IDExNi43NiA3MS41NyAxMTYuNjcgUTcxLjM4IDExNi41OSA3MS4xOCAxMTYuNDkgUTcwLjk4IDExNi4zOSA3MC43OCAxMTYuMzEgUTcwLjU4IDExNi4yMiA3MC4zOCAxMTYuMTUgUTcwLjE3IDExNi4wOCA2OS45NyAxMTYuMDIgUTY5Ljc4IDExNS45NSA2OS41NyAxMTUuODcgUTY5LjM3IDExNS43OSA2OS4xNyAxMTUuNjkgUTY4Ljk3IDExNS41OCA2OC43NyAxMTUuNDcgUTY4LjU3IDExNS4zNSA2OC4zOCAxMTUuMjUgUTY4LjE4IDExNS4xNiA2Ny45NyAxMTUuMDcgUTY3Ljc3IDExNC45OSA2Ny41NyAxMTQuOTAgUTY3LjM4IDExNC44MCA2Ny4xNyAxMTQuNjkgUTY2Ljk3IDExNC41NyA2Ni43OCAxMTQuNDUgUTY2LjU4IDExNC4zMiA2Ni4zOCAxMTQuMjIgUTY2LjE3IDExNC4xMSA2NS45NyAxMTQuMDEgUTY1Ljc3IDExMy45MCA2NS41NyAxMTMuNzcgUTY1LjM4IDExMy42MyA2NS4xNyAxMTMuNDYgUTY0Ljk3IDExMy4yOSA2NC43OCAxMTMuMTMgUTY0LjU4IDExMi45NiA2NC4zOSAxMTIuNzkgUTY0LjIxIDExMi42MiA2NC4wNSAxMTIuNDIgUTYzLjkwIDExMi4yMyA2My43NSAxMTIuMDUgUTYzLjYwIDExMS44NyA2My40NiAxMTEuNjkgUTYzLjMyIDExMS41MSA2My4yMiAxMTEuMzIgUTYzLjEyIDExMS4xMiA2My4wNSAxMTAuOTIgUTYyLjk4IDExMC43MyA2Mi45MiAxMTAuNTMgUTYyLjg1IDExMC4zMyA2Mi43OSAxMTAuMTIgUTYyLjc0IDEwOS45MiA2Mi42OCAxMDkuNzIgUTYyLjYzIDEwOS41MiA2Mi41OSAxMDkuMzIgUTYyLjU0IDEwOS4xMiA2Mi41MSAxMDguOTIgUTYyLjQ4IDEwOC43MiA2Mi40NiAxMDguNTIgUTYyLjQ0IDEwOC4zMiA2Mi40MyAxMDguMTIgUTYyLjQzIDEwNy45MyA2Mi40MyAxMDcuNzIgUTYyLjQzIDEwNy41MiA2Mi40NCAxMDcuMzIgUTYyLjQ1IDEwNy4xMiA2Mi40OCAxMDYuOTIgUTYyLjUwIDEwNi43MiA2Mi41NCAxMDYuNTIgUTYyLjU5IDEwNi4zMyA2Mi42NCAxMDYuMTIgUTYyLjY5IDEwNS45MiA2Mi43NCAxMDUuNzIgUTYyLjc5IDEwNS41MyA2Mi44NSAxMDUuMzMgUTYyLjkwIDEwNS4xMyA2Mi45NiAxMDQuOTMgUTYzLjAyIDEwNC43MiA2My4xMSAxMDQuNTIgUTYzLjIwIDEwNC4zMiA2My4zMyAxMDQuMTIgUTYzLjQ2IDEwMy45MyA2My42MCAxMDMuNzIgUTYzLjczIDEwMy41MiA2My44NCAxMDMuMzIgUTYzLjk1IDEwMy4xMiA2NC4wNyAxMDIuOTMgUTY0LjIwIDEwMi43MyA2NC4zNiAxMDIuNTUgUTY0LjUzIDEwMi4zNiA2NC43MyAxMDIuMjAgUTY0LjkzIDEwMi4wMyA2NS4xMyAxMDEuODYgUTY1LjMyIDEwMS42OSA2NS41MiAxMDEuNTUgUTY1LjcyIDEwMS40MCA2NS45MiAxMDEuMjggUTY2LjEyIDEwMS4xNyA2Ni4zMiAxMDEuMDkgUTY2LjUzIDEwMS4wMCA2Ni43MiAxMDAuOTMgUTY2LjkyIDEwMC44NSA2Ny4xMiAxMDAuNzYgUTY3LjMzIDEwMC42OCA2Ny41MiAxMDAuNTggUTY3LjcyIDEwMC40OSA2Ny45MiAxMDAuNDAgUTY4LjEyIDEwMC4zMSA2OC4zMiAxMDAuMjQgUTY4LjUyIDEwMC4xOCA2OC43MiAxMDAuMTQgUTY4LjkzIDEwMC4xMCA2OS4xMiAxMDAuMDcgUTY5LjMzIDEwMC4wNSA2OS41MyAxMDAuMDQgUTY5LjcyIDEwMC4wMiA2OS45MiAxMDAuMDEgWiIvPg0KICAgIDxwYXRoIGQ9Ik0gODQuMyAxMjcuNyBMIDg0LjMgMTAwLjMgTCA4OS4xIDEwMC4zIEwgOTkuMyAxMjAuMiBMIDEwOS41IDEwMC4zIEwgMTE0LjMgMTAwLjMgTCAxMTQuMyAxMjcuNyBMIDEwOS42IDEyNy43IEwgMTA5LjYgMTA5LjggTCAxMDAuNiAxMjcuNyBMIDk4LjAgMTI3LjcgTCA4OS4wIDEwOS44IEwgODkuMCAxMjcuNyBaIi8+DQogICAgPHBhdGggZD0iTSAxMjAuNSAxMDAuMyBMIDEzNi44IDEwMC4zIEwgMTM2LjggMTA0LjU1IEwgMTI1LjI1IDEwNC41NSBMIDEyNS4yNSAxMTEuOSBMIDEzNS4zIDExMS45IEwgMTM1LjMgMTE2LjE1IEwgMTI1LjI1IDExNi4xNSBMIDEyNS4yNSAxMjMuNDUgTCAxMzYuOCAxMjMuNDUgTCAxMzYuOCAxMjcuNyBMIDEyMC41IDEyNy43IFoiLz4NCiAgPC9nPg0KPC9zdmc+DQo=';
?>
<div class="sidebar" id="sidebar">
    <div class="sidebar-brand d-flex align-items-center justify-content-between px-3">
        <div class="d-flex align-items-center gap-2">
            <img src="<?php echo $tp_brand_icon_data_uri; ?>" alt="School ERP" style="width:28px;height:auto;flex-shrink:0;">
            <span class="brand-text fw-bold text-white" style="font-size:15px;line-height:1.1;">School ERP</span>
        </div>
        <i class="fa-solid fa-bars fs-5 sidebar-toggle-btn text-white" id="toggleSidebar" style="cursor: pointer;"></i>
    </div>

    <div class="sidebar-search">
        <input type="text" class="form-control form-control-sm search-input" placeholder="Search for menu items...">
    </div>

    <ul class="sidebar-menu">
        <!-- Dashboard -->
        <li>
            <a href="index.php" class="<?php echo ($tp_page === 'dashboard') ? 'active' : ''; ?>" title="Dashboard">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-house menu-icon"></i>
                    <span class="menu-text">Dashboard</span>
                </span>
            </a>
        </li>

        <?php if (tp_sb_ok('routine_view')): ?>
        <!-- Routine Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#tRoutineSubmenu" aria-expanded="<?php echo $tp_page === 'routine_view' ? 'true' : 'false'; ?>" title="Routine Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-table-cells-large menu-icon"></i>
                    <span class="menu-text">Routine Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu <?php echo $tp_page === 'routine_view' ? 'show' : ''; ?>" id="tRoutineSubmenu">
                <li><a href="index.php?page=routine_view" class="<?php echo $tp_page === 'routine_view' ? 'active' : ''; ?>">My Class Routine</a></li>
            </ul>
        </li>
        <?php endif; ?>

        <?php
        $tp_hr_mod_on = sp_module_enabled('hr');
        $tp_pending_leaves = 0;
        if ($tp_hr_mod_on && !empty($_SESSION['teacher_id']) && isset($pdo)) {
            try {
                $pl_st = $pdo->prepare("SELECT COUNT(*) FROM leave_registers WHERE employee_id = ? AND approval_status = 'Pending'");
                $pl_st->execute([(int) $_SESSION['teacher_id']]);
                $tp_pending_leaves = (int) $pl_st->fetchColumn();
            } catch (Throwable $e) {
                $tp_pending_leaves = 0;
            }
        }
        if (tp_sb_any(['hr_view_info', 'hr_update_info']) || ($tp_hr_mod_on && tp_sb_ok('leave_applications'))): ?>
        <!-- Human Resource -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#tHrSubmenu" aria-expanded="<?php echo in_array($tp_page, ['hr_view_info', 'hr_update_info', 'leave_applications'], true) ? 'true' : 'false'; ?>" title="Human Resource">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-user-tie menu-icon"></i>
                    <span class="menu-text">Human Resource</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu <?php echo in_array($tp_page, ['hr_view_info', 'hr_update_info', 'leave_applications'], true) ? 'show' : ''; ?>" id="tHrSubmenu">
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#tHrModuleSubmenu" aria-expanded="true" title="HR Module">
                        <span>HR Module</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested show" id="tHrModuleSubmenu">
                        <?php if (tp_sb_ok('hr_view_info')): ?><li><a href="index.php?page=hr_view_info" class="<?php echo $tp_page === 'hr_view_info' ? 'active' : ''; ?>">View Information</a></li><?php endif; ?>
                        <?php if (tp_sb_ok('hr_update_info')): ?><li><a href="index.php?page=hr_update_info" class="<?php echo $tp_page === 'hr_update_info' ? 'active' : ''; ?>">Update Information</a></li><?php endif; ?>
                        <?php if ($tp_hr_mod_on && tp_sb_ok('leave_applications')): ?>
                        <li>
                            <a href="index.php?page=leave_applications" class="<?php echo $tp_page === 'leave_applications' ? 'active' : ''; ?>">
                                <span>Leave Applications</span>
                                <?php if ($tp_pending_leaves > 0): ?><span class="badge bg-warning text-dark ms-1"><?php echo $tp_pending_leaves; ?></span><?php endif; ?>
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </li>
            </ul>
        </li>
        <?php endif; ?>

        <?php if (tp_sb_any(['result_exam_routine', 'teacher_exam_duty_plan', 'teacher_questions'])): ?>
        <!-- Exam Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#tExamSubmenu" aria-expanded="<?php echo in_array($tp_page, ['result_exam_routine', 'teacher_exam_duty_plan', 'teacher_questions'], true) ? 'true' : 'false'; ?>" title="Exam Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-file-pen menu-icon"></i>
                    <span class="menu-text">Exam Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu <?php echo in_array($tp_page, ['result_exam_routine', 'teacher_exam_duty_plan', 'teacher_questions'], true) ? 'show' : ''; ?>" id="tExamSubmenu">
                <?php if (tp_sb_ok('result_exam_routine')): ?><li><a href="index.php?page=result_exam_routine" class="<?php echo $tp_page === 'result_exam_routine' ? 'active' : ''; ?>">Exam Routine</a></li><?php endif; ?>
                <?php if (tp_sb_ok('teacher_exam_duty_plan')): ?><li><a href="index.php?page=teacher_exam_duty_plan" class="<?php echo $tp_page === 'teacher_exam_duty_plan' ? 'active' : ''; ?>">My Exam Duty Plan</a></li><?php endif; ?>
                <?php if (tp_sb_ok('teacher_questions')): ?><li><a href="index.php?page=teacher_questions" class="<?php echo $tp_page === 'teacher_questions' ? 'active' : ''; ?>">Question Upload</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <?php if (tp_sb_any(['result_marks_entry_subject', 'result_formative_entry', 'result_formative_report'])): ?>
        <!-- Result Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#tResultSubmenu" aria-expanded="<?php echo in_array($tp_page, ['result_marks_entry_subject', 'result_formative_entry', 'result_formative_report'], true) ? 'true' : 'false'; ?>" title="Result Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-award menu-icon"></i>
                    <span class="menu-text">Result Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu <?php echo in_array($tp_page, ['result_marks_entry_subject', 'result_formative_entry', 'result_formative_report'], true) ? 'show' : ''; ?>" id="tResultSubmenu">
                <?php if (tp_sb_ok('result_marks_entry_subject')): ?><li><a href="index.php?page=result_marks_entry_subject" class="<?php echo $tp_page === 'result_marks_entry_subject' ? 'active' : ''; ?>">Marks Entry (Subject)</a></li><?php endif; ?>
                <?php if (tp_sb_ok('result_formative_entry')): ?><li><a href="index.php?page=result_formative_entry" class="<?php echo $tp_page === 'result_formative_entry' ? 'active' : ''; ?>">Formative / Class Test Entry</a></li><?php endif; ?>
                <?php if (tp_sb_ok('result_formative_report')): ?><li><a href="index.php?page=result_formative_report" class="<?php echo $tp_page === 'result_formative_report' ? 'active' : ''; ?>">Formative / Class Test Report</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <?php if (tp_sb_any(['homework', 'lesson_plan', 'live_class', 'recorded_class'])): ?>
        <!-- E-Learning Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#tElearningSubmenu" aria-expanded="<?php echo in_array($tp_page, ['homework', 'lesson_plan', 'live_class', 'recorded_class'], true) ? 'true' : 'false'; ?>" title="E-Learning Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-laptop menu-icon"></i>
                    <span class="menu-text">E-Learning Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu <?php echo in_array($tp_page, ['homework', 'lesson_plan', 'live_class', 'recorded_class'], true) ? 'show' : ''; ?>" id="tElearningSubmenu">
                <?php if (tp_sb_ok('homework')): ?><li><a href="index.php?page=homework" class="<?php echo $tp_page === 'homework' ? 'active' : ''; ?>">Homework</a></li><?php endif; ?>
                <?php if (tp_sb_ok('lesson_plan')): ?><li><a href="index.php?page=lesson_plan" class="<?php echo $tp_page === 'lesson_plan' ? 'active' : ''; ?>">Lesson Plan</a></li><?php endif; ?>
                <?php if (tp_sb_ok('live_class')): ?><li><a href="index.php?page=live_class" class="<?php echo $tp_page === 'live_class' ? 'active' : ''; ?>">Live Class</a></li><?php endif; ?>
                <?php if (tp_sb_ok('recorded_class')): ?><li><a href="index.php?page=recorded_class" class="<?php echo $tp_page === 'recorded_class' ? 'active' : ''; ?>">Recorded Class</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>
    </ul>
</div>
