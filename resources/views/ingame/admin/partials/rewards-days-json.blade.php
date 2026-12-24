{{-- Used by the classic Universe Rewards page and the Admin Panel, whose forms have the id "rewardsForm". Every task row
     is four fields, and PHP drops the fields of a form beyond a limit without an error, so a long event would lose its
     last days: the filled task rows are sent as one field (days_json) instead. --}}
<script>
    document.getElementById('rewardsForm').addEventListener('formdata', function (e) {
        var days = {}, names = [];
        e.formData.forEach(function (value, name) {
            var parts = name.match(/^days\[(\d+)\]\[(\d+)\]\[(\w+)\]$/);
            if (!parts) { return; }
            names.push(name);
            // A day without any task is sent too: it stays empty.
            var day = days[parts[1]] = days[parts[1]] || {};
            (day[parts[2]] = day[parts[2]] || {})[parts[3]] = value;
        });
        names.forEach(function (name) { e.formData.delete(name); });
        Object.keys(days).forEach(function (day) {
            days[day] = Object.values(days[day]).filter(function (task) { return task.type !== ''; });
        });
        e.formData.set('days_json', JSON.stringify(days));
    });
</script>
