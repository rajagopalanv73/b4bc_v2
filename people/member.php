<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>B4B Member Slide Control</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f2f2f2;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
        }
        .box {
            background: #fff;
            padding: 30px 40px;
            border-radius: 15px;
            box-shadow: 0 0 15px rgba(0,0,0,0.2);
            text-align: center;
            width: 350px;
        }
        h2 {
            margin-bottom: 20px;
            color: #333;
        }
        input[type="number"] {
            width: 120px;
            padding: 10px;
            font-size: 1.2em;
            border-radius: 8px;
            border: 1px solid #ccc;
            text-align: center;
        }
        button {
            padding: 10px 20px;
            margin-top: 15px;
            font-size: 1em;
            cursor: pointer;
            border: none;
            border-radius: 8px;
            background: #007BFF;
            color: #fff;
        }
        button:hover {
            background: #0056c7;
        }
        .note {
            margin-top: 15px;
            font-size: 0.85em;
            color: #666;
        }
    </style>
</head>
<body>

<div class="box">
    <h2>Go to Member Slide</h2>

    <form action="slideshow.php" method="GET" target="projector">
        <label>Enter Member ID:</label><br><br>
        <input type="number" name="id" min="1" required placeholder="e.g. 3">
        <br><br>
        <button type="submit">Open Slide</button>
    </form>

    <div class="note">
        Opens the presentation slide in a new tab.<br>
        Drag that tab to projector/second monitor.
    </div>
</div>

</body>
</html>

