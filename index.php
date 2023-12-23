<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Interactive Command Executor with Termination</title>
</head>
<body>
    <h2>Command Executor with Stop Option</h2>
    <form id="commandForm">
        <label for="command">Enter Command:</label>
        <textarea id="command" name="command" rows="4" cols="50" placeholder="Type your command here (e.g., ls -l)"></textarea>
        <button type="submit">Run Command</button>
        <button type="button" id="stopButton" style="display: none;">Stop Execution</button>
    </form>

    <div>
        <h3>Output:</h3>
        <pre id="output"></pre>
    </div>

    <script>
        document.getElementById('commandForm').addEventListener('submit', function(event) {
            event.preventDefault();
            runCommand();
        });

        document.getElementById('stopButton').addEventListener('click', function() {
            stopCommand();
        });

        function runCommand() {
            const command = document.getElementById('command').value;
            document.getElementById('output').innerText = 'Executing...\n';
            document.getElementById('stopButton').style.display = 'inline';

            fetch('execute_command.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=start&command=${encodeURIComponent(command)}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.output) {
                    document.getElementById('output').innerText = data.output;
                } else if (data.error) {
                    document.getElementById('output').innerText = 'Error: ' + data.error;
                }
                document.getElementById('stopButton').style.display = 'none';
            })
            .catch(error => {
                console.error('Error:', error);
                document.getElementById('output').innerText = 'Error executing command';
                document.getElementById('stopButton').style.display = 'none';
            });
        }

        function stopCommand() {
            fetch('execute_command.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=terminate`
            })
            .then(response => response.json())
            .then(data => {
                if (data.message) {
                    document.getElementById('output').innerText += '\n' + data.message;
                } else if (data.error) {
                    document.getElementById('output').innerText += '\nError: ' + data.error;
                }
                document.getElementById('stopButton').style.display = 'none';
            })
            .catch(error => {
                console.error('Error:', error);
                document.getElementById('output').innerText += '\nError stopping command';
            });
        }
    </script>
</body>
</html>
